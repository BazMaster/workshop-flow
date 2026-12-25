/** The contract with the API. See docs/api.md. */

export type Role = 'manager' | 'designer' | 'worker'
export type Team = 'office' | 'design' | 'shop'
export type StageStatus = 'todo' | 'in_progress' | 'done'
export type OrderState = 'active' | 'completed' | 'cancelled'

/** YYYY-MM-DD in the workshop's time zone. */
export type Day = string
/** ISO 8601 in UTC. */
export type Moment = string

export interface Person {
  id: number
  name: string
  role: Role
}

export interface Session {
  user: Person | null
  demoMode: boolean
  workshop: {
    name: string
    /** Every day and time on the screen is in this zone, as "today" is. */
    timeZone: string
    today: Day
    /** Closed days from the "Closed days" page. Saturday and Sunday are always closed. */
    holidays: Day[]
  }
  /** Parts of the program that can be turned off. */
  modules: { materials: boolean }
  /** Null when nobody is signed in. */
  realtime: { key: string } | null
  upload: { maxBytes: number, extensions: string[] }
}

export interface Stage {
  id: number
  name: string
  team: Team
  status: StageStatus
  /** To do, and everything it depends on is done. */
  ready: boolean
  durationDays: number
  delayDays: number
  delayReason: string | null
  notBefore: Day | null
  holdUntil: Day | null
  holdReason: string | null
  /** Ids of stages of the same order. */
  dependsOn: number[]
  /** Real days for finished work, calculated ones for the rest. Null in a cancelled order, unless real. */
  start: Day | null
  finish: Day | null
  baselineStart: Day
  baselineFinish: Day
  /** Working days between the baseline finish and the current finish. Negative means earlier. */
  movedDays: number
  /** What the signed-in person may do right now, by role and by state. */
  can: { start: boolean, finish: boolean, delay: boolean, hold: boolean, stepBack: boolean, correctDates: boolean }
  /** Missing when the materials module is off. */
  materials?: StageMaterials
}

/** Calculated by the server from the dates and today. */
export type MaterialState = 'no_date' | 'expected' | 'late' | 'arrived'

/** One thing that a stage needs before it can start. */
export interface Material {
  id: number
  name: string
  /** A decimal number as text, for example "2.5". */
  quantity: string | null
  unit: string | null
  /** The first day on which it can be used. */
  expectedOn: Day | null
  arrivedOn: Day | null
  arrivedBy: string | null
  state: MaterialState
}

export interface StageMaterials {
  items: Material[]
  can: { change: boolean, setDate: boolean, arrive: boolean }
}

export interface FileVersion {
  id: number
  number: number
  originalName: string
  size: number
  uploadedBy: string
  createdAt: Moment
}

export interface OrderFile {
  id: number
  name: string
  /** Newest first. */
  versions: FileVersion[]
}

export interface Order {
  id: number
  number: string
  title: string
  customer: string
  customerContact: string | null
  /** Only managers get this field. */
  internalNote?: string | null
  startDate: Day
  dueDate: Day
  state: OrderState
  cancelReason: string | null
  version: number
  /** Null in a cancelled order. lateDays is 0 when the order is on time. */
  forecast: { finish: Day, lateDays: number } | null
  /** False when a stage that has not started waits for a material without a date. */
  forecastConfirmed: boolean
  /** In plan order. */
  stages: Stage[]
  files: OrderFile[]
  can: { edit: boolean, cancel: boolean, restore: boolean, upload: boolean }
}

export interface PlanStage {
  /** Id of an existing stage as a string, or any other text for a new one. */
  key: string
  name: string
  team: Team
  durationDays: number
  notBefore: Day | null
  dependsOn: string[]
}

export interface Plan {
  title: string
  customer: string
  customerContact: string | null
  internalNote: string | null
  startDate: Day
  dueDate: Day
  stages: PlanStage[]
}

export type HistoryAction =
  | 'order.created'
  | 'order.updated'
  | 'order.cancelled'
  | 'order.restored'
  | 'stage.started'
  | 'stage.finished'
  | 'stage.stepped_back'
  | 'stage.delayed'
  | 'stage.held'
  | 'stage.dates_corrected'
  | 'materials.added'
  | 'materials.changed'
  | 'materials.expected'
  | 'materials.arrived'
  | 'materials.arrival_undone'
  | 'materials.removed'
  | 'file.added'
  | 'file.version_added'

export interface HistoryChange {
  /** For example "dueDate", "durationDays", "stage" (added or removed), "dependsOn". */
  field: string
  /** Set when the change belongs to a stage. */
  stage: string | null
  /** The thing inside the stage that has the field: the name of a material. */
  item?: string
  from: string | number | null
  to: string | number | null
  /** True when the role may not see the values. Then from and to are null. */
  hidden: boolean
}

export interface HistoryEntry {
  id: number
  action: HistoryAction
  actor: { name: string, role: Role }
  stage: string | null
  reason: string | null
  changes: HistoryChange[]
  forecastBefore: Day | null
  forecastAfter: Day | null
  orderVersion: number
  createdAt: Moment
}

export interface ClosedDay {
  day: Day
  name: string | null
}

export interface ClosedDayChange {
  id: number
  action: 'closed' | 'opened'
  /** Null for days that came from the settings file of v0.1. */
  actor: string | null
  /** Working days, the earliest first. */
  days: Day[]
  name: string | null
  createdAt: Moment
}

export interface ClosedDays {
  /** The earliest first. */
  days: ClosedDay[]
  /** Newest first. */
  changes: ClosedDayChange[]
  can: { edit: boolean }
}

/** Body of a 409 answer. */
export interface Conflict {
  code: 'order_changed'
  message: string
  order: Order
  /** What happened since the version you sent, newest first. */
  changes: HistoryEntry[]
}
