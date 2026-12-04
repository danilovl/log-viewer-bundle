import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

export interface AppNotification {
  id: string
  type: 'warning' | 'error'
  title: string
  message: string
}

export const useNotificationStore = defineStore('notification', () => {
  const groups = ref<Record<string, AppNotification[]>>({})
  const dismissed = ref<Set<string>>(new Set())

  function dismissKey(notification: AppNotification): string {
    return notification.id + '|' + notification.message
  }

  const notifications = computed<AppNotification[]>(() => {
    return Object.values(groups.value)
      .flat()
      .filter((notification) => {
        return !dismissed.value.has(dismissKey(notification))
      })
  })

  const hasError = computed(() => {
    return notifications.value.some((notification) => {
      return notification.type === 'error'
    })
  })

  function setGroup(group: string, items: AppNotification[]): void {
    groups.value = { ...groups.value, [group]: items }

    const activeKeys = new Set(Object.values(groups.value).flat().map(dismissKey))
    dismissed.value = new Set(
      [...dismissed.value].filter((key) => {
        return activeKeys.has(key)
      }),
    )
  }

  function clearGroup(group: string): void {
    setGroup(group, [])
  }

  function dismiss(notification: AppNotification): void {
    dismissed.value = new Set([...dismissed.value, dismissKey(notification)])
  }

  return {
    notifications,
    hasError,
    setGroup,
    clearGroup,
    dismiss,
  }
})
