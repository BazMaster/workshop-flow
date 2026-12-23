import type { Role, Stage, Team } from '~/types/api'

export const TEAMS: Team[] = ['office', 'design', 'shop']

export const TEAM_LABELS: Record<Team, string> = {
  office: 'Office',
  design: 'Design',
  shop: 'Shop',
}

export const ROLE_LABELS: Record<Role, string> = {
  manager: 'Manager',
  designer: 'Designer',
  worker: 'Worker',
}

/** How a stage looks and reads: "to do" is split into ready and waiting. */
export type StageLook = 'done' | 'in_progress' | 'ready' | 'waiting'

export const LOOK_LABELS: Record<StageLook, string> = {
  done: 'Done',
  in_progress: 'In progress',
  ready: 'Ready',
  waiting: 'Waiting',
}

export function stageLook(stage: Pick<Stage, 'status' | 'ready'>): StageLook {
  if (stage.status !== 'todo') return stage.status
  return stage.ready ? 'ready' : 'waiting'
}

/** "1 day", "3 days" */
export function countDays(days: number): string {
  return `${days} ${Math.abs(days) === 1 ? 'day' : 'days'}`
}

/** "2 days later than planned". Null when the stage has not moved. */
export function movedText(movedDays: number): string | null {
  if (movedDays === 0) return null
  return `${countDays(Math.abs(movedDays))} ${movedDays > 0 ? 'later' : 'earlier'} than planned`
}

/** Workers start with their own work, everybody else with the board. */
export function homeOf(role: Role): string {
  return role === 'worker' ? '/shop' : '/'
}
