import { NextRequest, NextResponse } from 'next/server'
import { ADMIN_COOKIE } from '@/lib/security'
import { hasTrustedOrigin } from '@/lib/http'

export async function POST(request: NextRequest) {
  if (!hasTrustedOrigin(request)) return NextResponse.json({ error: 'Недоверенный источник запроса.' }, { status: 403 })
  const response = NextResponse.json({ ok: true })
  response.cookies.set(ADMIN_COOKIE, '', { httpOnly: true, secure: true, sameSite: 'none', path: '/', maxAge: 0 })
  return response
}
