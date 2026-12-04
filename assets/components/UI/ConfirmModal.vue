<template>
  <Transition name="modal">
    <div v-if="isOpen" class="modal-overlay" @click.self="modalStore.handleCancel">
      <div
        class="modal-content confirm-modal"
        :class="'confirm-' + type"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="confirm-modal-title"
        aria-describedby="confirm-modal-message"
      >
        <button class="modal-close confirm-close" :aria-label="t('cancel')" @click="modalStore.handleCancel">
          <IconClose :width="18" :height="18" />
        </button>

        <div class="confirm-body">
          <div class="confirm-icon">
            <IconDelete v-if="type === 'danger'" :width="22" :height="22" />
            <IconFileX v-else-if="type === 'warning'" :width="22" :height="22" />
            <IconInfo v-else :width="22" :height="22" />
          </div>
          <div class="confirm-text">
            <h3 id="confirm-modal-title">{{ title || t('delete') }}</h3>
            <p id="confirm-modal-message">{{ message }}</p>
          </div>
        </div>

        <div class="confirm-footer">
          <button ref="cancelButton" class="btn btn-ghost" @click="modalStore.handleCancel">
            {{ cancelText || t('cancel') }}
          </button>
          <button class="btn confirm-action" @click="modalStore.handleConfirm">
            <IconDelete v-if="type === 'danger'" :width="15" :height="15" />
            <IconFileX v-else-if="type === 'warning'" :width="15" :height="15" />
            {{ confirmText || t('apply') }}
          </button>
        </div>
      </div>
    </div>
  </Transition>
</template>

<script setup lang="ts">
import { nextTick, onUnmounted, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useModalStore } from '@/stores/useModalStore'
import { useI18n } from '@/i18n/useI18n'
import IconClose from '@/components/icons/IconClose.vue'
import IconDelete from '@/components/icons/IconDelete.vue'
import IconFileX from '@/components/icons/IconFileX.vue'
import IconInfo from '@/components/icons/IconInfo.vue'

const modalStore = useModalStore()
const { isOpen, title, message, confirmText, cancelText, type } = storeToRefs(modalStore)
const { t } = useI18n()
const cancelButton = ref<HTMLButtonElement | null>(null)

function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') {
    modalStore.handleCancel()
  }
}

watch(isOpen, async (open) => {
  if (open) {
    document.addEventListener('keydown', onKeydown)
    await nextTick()
    cancelButton.value?.focus()

    return
  }

  document.removeEventListener('keydown', onKeydown)
})

onUnmounted(() => {
  document.removeEventListener('keydown', onKeydown)
})
</script>
