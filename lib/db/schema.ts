import { boolean, char, integer, pgTable, text, timestamp, uuid, varchar } from 'drizzle-orm/pg-core'

export const classMembers = pgTable('class_members', {
  id: uuid('id').defaultRandom().primaryKey(),
  fullName: varchar('full_name', { length: 120 }).notNull(),
  codeHash: text('code_hash').notNull().unique(),
  isActive: boolean('is_active').notNull().default(true),
  createdAt: timestamp('created_at', { withTimezone: true }).notNull().defaultNow(),
})

export const musicPosts = pgTable('music_posts', {
  id: uuid('id').defaultRandom().primaryKey(),
  authorId: uuid('author_id').notNull().references(() => classMembers.id, { onDelete: 'restrict' }),
  kind: varchar('kind', { length: 16 }).notNull(),
  title: varchar('title', { length: 160 }).notNull(),
  artist: varchar('artist', { length: 160 }),
  url: varchar('url', { length: 2048 }).notNull(),
  isVisible: boolean('is_visible').notNull().default(true),
  createdAt: timestamp('created_at', { withTimezone: true }).notNull().defaultNow(),
  updatedAt: timestamp('updated_at', { withTimezone: true }).notNull().defaultNow(),
})

export const classAdmins = pgTable('class_admins', {
  id: uuid('id').defaultRandom().primaryKey(),
  email: varchar('email', { length: 254 }).notNull().unique(),
  passwordHash: text('password_hash').notNull(),
  createdAt: timestamp('created_at', { withTimezone: true }).notNull().defaultNow(),
  isActive: boolean('is_active').notNull().default(true),
})

export const adminLoginAttempts = pgTable('class_admin_login_attempts', {
  ipHash: char('ip_hash', { length: 64 }).primaryKey(),
  attemptCount: integer('attempt_count').notNull().default(0),
  windowStartedAt: timestamp('window_started_at', { withTimezone: true }).notNull().defaultNow(),
  lockedUntil: timestamp('locked_until', { withTimezone: true }),
})
