export type Kind = 'attend' | 'bring' | 'help' | 'team'
export type ClosedReason = 'full' | 'deadline' | 'past' | null

export interface Item {
  id: number
  kind: Kind
  title: string
  hint: string | null
  target: number | null
  unit: string | null
  slot_starts_at: string | null
  slot_ends_at: string | null
  deadline: string | null
  taken: number
  signups: number
  remaining: number | null
  open: boolean
  closed_reason: ClosedReason
  whats: { what: string; count: number }[]
}

export interface PublicEvent {
  slug: string
  title: string
  starts_at: string
  ends_at: string
  location: string | null
  description: string | null
  phone: string | null
  external_url: string | null
  items: Item[]
  missing: { item_id: number; text: string }[]
}

/** Kurzfassung einer Veranstaltung für den Kalender */
export interface CalendarEvent {
  slug: string
  title: string
  starts_at: string
  ends_at: string
  location: string | null
  description: string | null
  external_url: string | null
  past: boolean
  /** Zahl der Posten und der davon noch offenen */
  items: number
  open: number
  missing: string[]
}

export interface CalendarResponse {
  year: number
  years: { first: number; last: number }
  events: CalendarEvent[]
}

export interface OwnSignup {
  name: string
  count: number
  what: string | null
  message: string | null
  contact: string | null
  cancellable: boolean
  item: Pick<Item, 'id' | 'kind' | 'title' | 'unit' | 'slot_starts_at' | 'slot_ends_at'>
  event: Pick<PublicEvent, 'slug' | 'title' | 'starts_at' | 'ends_at' | 'location' | 'phone'>
}
