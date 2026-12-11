import { api } from '../../../lib/api/client'
import type { NotificationInboxResponse, UserNotification } from '../types/notification'

export async function fetchNotifications(page = 1): Promise<NotificationInboxResponse> {
  const result = await api(`/api/v1/notifications?per_page=25&page=${page}`)
  return {
    data: Array.isArray(result.data) ? result.data as UserNotification[] : [],
    meta: {
      unread_count: result.meta?.unread_count ?? 0,
      pagination: result.meta?.pagination,
    },
  }
}

export async function markNotificationRead(id: number): Promise<UserNotification> {
  const result = await api(`/api/v1/notifications/${id}/read`, { method: 'PATCH' })
  const data = result.data as { notification?: UserNotification } | undefined
  if (!data?.notification) throw new Error('Respons penandaan notifikasi tidak valid.')
  return data.notification
}
