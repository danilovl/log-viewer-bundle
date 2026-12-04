<template>
  <div>
    <div class="log-stats-row">
      <div class="stat-card stat-card-inline">
        <div class="stat-card-title">{{ t('filePath') }}:</div>
        <div v-tooltip="store.source.path" class="stat-card-value">{{ store.source.path || '-' }}</div>
      </div>

      <div class="stat-card stat-card-inline">
        <div class="stat-card-title">{{ t('fileSize') }}:</div>
        <div class="stat-card-value">{{ fileSizeFormatted }}</div>
      </div>

      <div v-if="store.source.parserType" class="stat-card stat-card-inline">
        <div class="stat-card-title">{{ t('parser') }}:</div>
        <div class="stat-card-value">
          <span class="parser-chip">{{ store.source.parserType }}</span>
        </div>
      </div>

      <div v-if="store.source.host" class="stat-card stat-card-inline">
        <div class="stat-card-title">{{ t('remoteHost') }}:</div>
        <div class="stat-card-value">{{ store.source.host }}</div>
      </div>

      <div class="log-stats-actions">
        <button
          class="btn-icon btn-bookmarks-toggle"
          :class="{ active: store.filters.filterBookmarks }"
          :title="t('bookmarksTitle')"
          @click="store.filters.filterBookmarks = !store.filters.filterBookmarks"
        >
          <IconStar :width="14" :height="14" :fill="store.filters.filterBookmarks ? 'currentColor' : 'none'" />
          <span v-if="sourceBookmarksCount > 0" class="badge-bookmarks">
            {{ sourceBookmarksCount }}
          </span>
        </button>
        <button
          class="btn-icon btn-view"
          :class="{ disabled: !store.source.isReadable }"
          :title="store.source.isReadable ? t('viewContent') : t('noReadPermission')"
          :disabled="!store.source.isReadable"
          @click="handleViewContent"
        >
          <IconEye :width="14" :height="14" />
        </button>
        <button
          v-if="store.source.canDownload"
          class="btn-icon btn-download"
          :class="{ disabled: !store.source.isDownloadable }"
          :title="store.source.isDownloadable ? t('download') : t('noDownloadPermission')"
          :disabled="!store.source.isDownloadable"
          @click="store.downloadFile(store.source.id)"
        >
          <IconDownload :width="14" :height="14" />
        </button>
        <button
          v-if="store.source.canDelete"
          class="btn-icon btn-clear"
          :class="{ disabled: !store.source.isDeletable }"
          :title="store.source.isDeletable ? t('clear') : t('noDeletePermission')"
          :disabled="!store.source.isDeletable"
          @click="store.clearFile(store.source.id, getFileName(store.source.path))"
        >
          <IconFileX :width="14" :height="14" />
        </button>
        <button
          v-if="store.source.canDelete"
          class="btn-icon btn-delete"
          :class="{ disabled: !store.source.isDeletable }"
          :title="store.source.isDeletable ? t('delete') : t('noDeletePermission')"
          :disabled="!store.source.isDeletable"
          @click="store.deleteFile(store.source.id, getFileName(store.source.path))"
        >
          <IconDelete :width="14" :height="14" />
        </button>
      </div>
    </div>

    <div v-if="store.effective.logPageStatisticEnabled" class="stats-grid small log-stats-grid">
      <div class="stat-card accent-card accent-primary">
        <div class="stat-card-title">{{ t('totalEntries') }}</div>
        <div class="stat-card-value log-stats-value">
          <DotLoader v-if="store.entries.statsLoadingDelayed" />
          <template v-else>{{ entriesCountFormatted }}</template>
        </div>
      </div>
      <div class="stat-card accent-card accent-danger">
        <div class="stat-card-title">{{ t('errors') }}</div>
        <div class="stat-card-value log-stats-value is-danger">
          <DotLoader v-if="store.entries.statsLoadingDelayed" />
          <template v-else>{{ store.entries.errorCount?.toLocaleString() ?? '-' }}</template>
        </div>
      </div>
      <div class="stat-card accent-card accent-success">
        <div class="stat-card-title">{{ t('topChannel') }}</div>
        <div class="stat-card-value log-stats-value">
          <DotLoader v-if="store.entries.statsLoadingDelayed" />
          <template v-else>{{ store.entries.topChannel || '-' }}</template>
        </div>
      </div>
      <div class="stat-card accent-card accent-muted">
        <div class="stat-card-title">{{ t('lastModified') }}</div>
        <div class="stat-card-value log-stats-modified">
          <DotLoader v-if="store.entries.statsLoadingDelayed" />
          <template v-else>{{ formattedModified }}</template>
        </div>
      </div>
      <div v-if="store.entries.stats?.calculatedAt" class="stat-card accent-card accent-muted">
        <div class="stat-card-title">{{ t('dataTime') }}</div>
        <div class="stat-card-value log-stats-modified">
          <DotLoader v-if="store.entries.statsLoadingDelayed" />
          <template v-else>{{ formattedCalculated }}</template>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import { useLogStore } from '@/stores/useLogStore'
import { useI18n } from '@/i18n/useI18n'
import { useLogBookmarks } from '@/stores/log/useLogBookmarks'
import { formatBytes, formatDateTime, getFileName } from '@/utils/format'
import IconDownload from '@/components/icons/IconDownload.vue'
import IconDelete from '@/components/icons/IconDelete.vue'
import IconFileX from '@/components/icons/IconFileX.vue'
import IconEye from '@/components/icons/IconEye.vue'
import IconStar from '@/components/icons/IconStar.vue'
import DotLoader from '@/components/UI/DotLoader.vue'

const store = useLogStore()
const { t } = useI18n()
const { sourceBookmarksCount } = useLogBookmarks()
const router = useRouter()

const entriesCountFormatted = computed(() => {
  if (!store.entries.stats) {
    return '-'
  }

  return store.entries.stats?.total?.toLocaleString() ?? '-'
})

const fileSizeFormatted = computed(() => {
  return formatBytes(store.source.size || 0)
})

const formattedModified = computed(() => {
  return formatDateTime(store.entries.stats?.updatedAt) || t('na')
})

const formattedCalculated = computed(() => {
  return formatDateTime(store.entries.stats?.calculatedAt) || t('na')
})

function handleViewContent(): void {
  const url = router.resolve({
    name: 'file-reader',
    params: { sourceId: store.source.id },
    query: { line: 0 },
  }).href
  window.open(url, '_blank')
}
</script>
