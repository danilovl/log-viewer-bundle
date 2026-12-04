<template>
  <div v-if="notifications.length > 0" ref="root" class="header-notifications" @click.stop>
    <button
      class="header-notice"
      :class="hasError ? 'is-error' : 'is-warning'"
      :aria-expanded="isOpen"
      :title="t('notifications')"
      @click="isOpen = !isOpen"
    >
      <IconAlert :width="15" :height="15" />
      <span class="header-notice-text">{{ notifications[0].title }}</span>
      <span v-if="notifications.length > 1" class="header-notice-count">+{{ notifications.length - 1 }}</span>
    </button>

    <div v-if="isOpen" class="header-notice-panel" role="dialog" :aria-label="t('notifications')">
      <div class="header-notice-panel-title">{{ t('notifications') }}</div>
      <ul class="header-notice-list">
        <li
          v-for="notification in notifications"
          :key="notification.id"
          class="header-notice-item"
          :class="'is-' + notification.type"
        >
          <IconAlert class-name="header-notice-item-icon" :width="16" :height="16" />
          <div class="header-notice-item-body">
            <div class="header-notice-item-title">{{ notification.title }}</div>
            <div class="header-notice-item-message">{{ notification.message }}</div>
          </div>
          <button
            class="header-notice-dismiss"
            :title="t('dismiss')"
            :aria-label="t('dismiss')"
            @click="notificationStore.dismiss(notification)"
          >
            <IconClose :width="14" :height="14" />
          </button>
        </li>
      </ul>
    </div>
  </div>
</template>

<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useNotificationStore } from '@/stores/useNotificationStore'
import { useI18n } from '@/i18n/useI18n'
import IconAlert from '@/components/icons/IconAlert.vue'
import IconClose from '@/components/icons/IconClose.vue'

const notificationStore = useNotificationStore()
const { notifications, hasError } = storeToRefs(notificationStore)
const { t } = useI18n()

const isOpen = ref(false)
const root = ref<HTMLElement | null>(null)

function onDocumentClick(event: MouseEvent): void {
  if (root.value && !root.value.contains(event.target as Node)) {
    isOpen.value = false
  }
}

function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') {
    isOpen.value = false
  }
}

watch(
  () => {
    return notifications.value.length
  },
  (length) => {
    if (length === 0) {
      isOpen.value = false
    }
  },
)

onMounted(() => {
  document.addEventListener('click', onDocumentClick)
  document.addEventListener('keydown', onKeydown)
})

onUnmounted(() => {
  document.removeEventListener('click', onDocumentClick)
  document.removeEventListener('keydown', onKeydown)
})
</script>
