import type { Item } from '../types'

export interface Member { id: number; name: string; email: string }

export interface TeamSignup {
  id: number
  name: string | null
  count: number
  what: string | null
  message: string | null
  contact: string | null
  consent_at: string | null
  by_team: boolean
  inserted_at: string
  anonymized: boolean
}

export interface TeamItem extends Item {
  stand: string
  local: { slot_starts_at: string | null; slot_ends_at: string | null; deadline: string | null }
  signup_list: TeamSignup[]
}

export interface TeamEvent {
  id: number
  title: string
  slug: string
  starts_at: string
  ends_at: string
  location: string | null
  description: string | null
  phone: string | null
  external_url: string | null
  contact_id: number | null
  deputy_id: number | null
  local: { starts_at: string; ends_at: string }
  url: string
  past: boolean
  missing: string[]
  missing_text: string
  items: TeamItem[]
}

export interface TeamEventSummary {
  id: number
  title: string
  slug: string
  starts_at: string
  ends_at: string
  past: boolean
  external_url: string | null
  signups: number
  missing: string[]
}

export type FieldErrors = Record<string, string>
