import { drizzle } from 'drizzle-orm/node-postgres'
import { Pool } from 'pg'
import * as schema from './schema'

const globalForDatabase = globalThis as typeof globalThis & { classPlaylistPool?: Pool }

if (!process.env.DATABASE_URL) {
  throw new Error('DATABASE_URL is required to connect to the class playlist database.')
}

export const pool = globalForDatabase.classPlaylistPool ?? new Pool({
  connectionString: process.env.DATABASE_URL,
  max: 5,
  idleTimeoutMillis: 10_000,
  connectionTimeoutMillis: 5_000,
  ssl: process.env.NODE_ENV === 'production' ? { rejectUnauthorized: true } : undefined,
})

if (process.env.NODE_ENV !== 'production') globalForDatabase.classPlaylistPool = pool

export const db = drizzle(pool, { schema })
