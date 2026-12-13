import { NextRequest, NextResponse } from 'next/server'
import { and, eq, sql } from 'drizzle-orm'
import { db } from '@/lib/db'
import { adminLoginAttempts, classAdmins } from '@/lib/db/schema'
import { ADMIN_COOKIE, createAdminCookie, digestIp, requireSessionSecret, verifyPassword } from '@/lib/security'
import { hasTrustedOrigin } from '@/lib/http'

export const runtime = 'nodejs'
const MAX_ATTEMPTS = 5
const DUMMY_PASSWORD_HASH = `scrypt$${'00'.repeat(16)}$${'00'.repeat(64)}`

export async function POST(request: NextRequest) {
  if (!hasTrustedOrigin(request)) return NextResponse.json({ error: 'Недоверенный источник запроса.' }, { status: 403 })
  try {
    requireSessionSecret()
    const body = await request.json()
    const email = typeof body?.email === 'string' ? body.email.trim().toLowerCase() : ''
    const password = typeof body?.password === 'string' ? body.password : ''
    if (!email || email.length > 254 || !/^\S+@\S+\.\S+$/.test(email) || password.length > 256) {
      return NextResponse.json({ error: 'Неверный email или пароль.' }, { status: 400 })
    }
    const forwarded = request.headers.get('x-real-ip')?.trim() || request.headers.get('x-forwarded-for')?.split(',').at(-1)?.trim() || 'unknown'
    const ipHash = digestIp(forwarded)
    const [attempt] = await db.select().from(adminLoginAttempts).where(eq(adminLoginAttempts.ipHash, ipHash)).limit(1)
    const now = new Date()
    if (attempt?.lockedUntil && attempt.lockedUntil > now) {
      return NextResponse.json({ error: 'Слишком много попыток. Попробуйте позже.' }, { status: 429 })
    }

    const [admin] = await db.select().from(classAdmins)
      .where(and(eq(classAdmins.email, email), eq(classAdmins.isActive, true)))
      .limit(1)
    const passwordMatches = password.length >= 1 && verifyPassword(password, admin?.passwordHash ?? DUMMY_PASSWORD_HASH)
    const valid = !!admin && passwordMatches
    if (!valid) {
      const expiredWindow = sql`${adminLoginAttempts.windowStartedAt} < NOW() - INTERVAL '15 minutes'`
      const nextAttemptCount = sql`CASE WHEN ${expiredWindow} THEN 1 ELSE ${adminLoginAttempts.attemptCount} + 1 END`
      const [updatedAttempt] = await db.insert(adminLoginAttempts).values({ ipHash, attemptCount: 1, windowStartedAt: now })
        .onConflictDoUpdate({
          target: adminLoginAttempts.ipHash,
          set: {
            attemptCount: nextAttemptCount,
            windowStartedAt: sql`CASE WHEN ${expiredWindow} THEN NOW() ELSE ${adminLoginAttempts.windowStartedAt} END`,
            lockedUntil: sql`CASE WHEN ${nextAttemptCount} >= ${MAX_ATTEMPTS} THEN NOW() + INTERVAL '15 minutes' ELSE NULL END`,
          },
        })
        .returning({ attemptCount: adminLoginAttempts.attemptCount, lockedUntil: adminLoginAttempts.lockedUntil })
      const isLocked = Boolean(updatedAttempt?.lockedUntil && updatedAttempt.lockedUntil > now)
      return NextResponse.json({ error: isLocked ? 'Слишком много попыток. Попробуйте позже.' : 'Неверный email или пароль.' }, { status: isLocked ? 429 : 401 })
    }

    await db.delete(adminLoginAttempts).where(eq(adminLoginAttempts.ipHash, ipHash))
    const response = NextResponse.json({ ok: true })
    response.cookies.set(ADMIN_COOKIE, createAdminCookie(admin.id), {
      httpOnly: true,
      secure: true,
      sameSite: 'none',
      path: '/',
      maxAge: 60 * 60 * 8,
    })
    return response
  } catch {
    return NextResponse.json({ error: 'Вход временно недоступен. Проверьте настройки сервера.' }, { status: 503 })
  }
}
