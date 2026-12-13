import { NextRequest, NextResponse } from 'next/server'
import { sql } from 'drizzle-orm'
import { db } from '@/lib/db'
import { classAdmins, classMembers } from '@/lib/db/schema'
import { generateAccessCode, hashAccessCode, hashPassword, verifySetupToken } from '@/lib/security'
import { hasTrustedOrigin } from '@/lib/http'

export const runtime = 'nodejs'

export async function GET() {
  try {
    const [admin] = await db.select({ id: classAdmins.id }).from(classAdmins).limit(1)
    const secret = process.env.SESSION_SECRET
    return NextResponse.json({ setupAvailable: !admin && Boolean(process.env.ADMIN_SETUP_TOKEN) && Boolean(secret && secret.length >= 32) })
  } catch {
    return NextResponse.json({ setupAvailable: false }, { status: 503 })
  }
}

export async function POST(request: NextRequest) {
  if (!hasTrustedOrigin(request)) return NextResponse.json({ error: 'Недоверенный источник запроса.' }, { status: 403 })
  try {
    const body = await request.json()
    const setupToken = typeof body?.setupToken === 'string' ? body.setupToken : ''
    const email = typeof body?.email === 'string' ? body.email.trim().toLowerCase() : ''
    const password = typeof body?.password === 'string' ? body.password : ''
    if (!verifySetupToken(setupToken)) return NextResponse.json({ error: 'Настройка администратора недоступна.' }, { status: 403 })
    if (!/^\S+@\S+\.\S+$/.test(email) || email.length > 254 || password.length < 12 || password.length > 128) {
      return NextResponse.json({ error: 'Укажите корректный email и пароль длиной от 12 до 128 символов.' }, { status: 400 })
    }

    const result = await db.transaction(async (tx) => {
      await tx.execute(sql`SELECT pg_advisory_xact_lock(81712026)`)
      const [existingAdmin] = await tx.select({ id: classAdmins.id }).from(classAdmins).limit(1)
      if (existingAdmin) return null

      const [admin] = await tx.insert(classAdmins).values({ email, passwordHash: hashPassword(password) }).returning({ id: classAdmins.id })
      const existingMembers = await tx.select({ fullName: classMembers.fullName, codeHash: classMembers.codeHash }).from(classMembers)
      const usedHashes = new Set(existingMembers.map((member) => member.codeHash))
      const issuedCodes: Array<{ name: string; code: string }> = []

      for (let index = existingMembers.length; index < 16; index += 1) {
        let code = generateAccessCode()
        let codeHash = hashAccessCode(code)
        while (usedHashes.has(codeHash)) {
          code = generateAccessCode()
          codeHash = hashAccessCode(code)
        }
        const name = `Участник ${String(index + 1).padStart(2, '0')}`
        await tx.insert(classMembers).values({ fullName: name, codeHash })
        usedHashes.add(codeHash)
        issuedCodes.push({ name, code })
      }
      return { adminId: admin.id, issuedCodes }
    })

    if (!result) return NextResponse.json({ error: 'Администратор уже создан. Войдите через страницу входа.' }, { status: 409 })
    return NextResponse.json({ ok: true, adminId: result.adminId, issuedCodes: result.issuedCodes }, { status: 201, headers: { 'Cache-Control': 'no-store' } })
  } catch {
    return NextResponse.json({ error: 'Не удалось завершить настройку. Проверьте email и повторите попытку.' }, { status: 503 })
  }
}
