export type UserNotification = {
  id: number
  event_id: string
  recipient_user_id: number
  branch_id: number | null
  type: string
  title: string
  body: string
  data: {
    approval_request_id?: number
    document_type?: string
    document_id?: number | string
    status?: string
    action?: string | null
    step_no?: number | null
  }
  read_at: string | null
  created_at: string
}

export type NotificationInboxResponse = {
  data: UserNotification[]
  meta: {
    unread_count: number
    pagination?: {
      current_page: number
      last_page: number
      total: number
    }
  }
}
