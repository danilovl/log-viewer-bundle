<template>
  <aside v-if="!store.isZenMode" :class="['sidebar', { 'mobile-open': store.sidebarMobileOpen }]">
    <div class="sidebar-header">
      <div class="logo">
        <IconLogo :width="22" :height="22" />
        <span>{{ t('logViewer') }}</span>
      </div>
    </div>

    <nav class="sidebar-nav">
      <router-link id="btn-show-dashboard" to="/dashboard" class="nav-item" active-class="active">
        <span class="nav-icon-tile tone-primary"><IconDashboard class-name="nav-icon" :width="15" :height="15" /></span>
        <span class="nav-text">{{ t('dashboard') }}</span>
      </router-link>
      <router-link
        v-if="store.config.liveLogPageEnabled"
        id="btn-show-live"
        to="/live"
        class="nav-item"
        active-class="active"
      >
        <span class="nav-icon-tile tone-success"><IconZap class-name="nav-icon" :width="15" :height="15" /></span>
        <span class="nav-text">{{ t('liveUpdate') }}</span>
        <span class="nav-live-dot"></span>
      </router-link>
      <router-link id="btn-show-global-search" to="/global-search" class="nav-item" active-class="active">
        <span class="nav-icon-tile tone-info"><IconSearch class-name="nav-icon" :width="15" :height="15" /></span>
        <span class="nav-text">{{ t('globalSearch') }}</span>
      </router-link>
      <router-link id="btn-show-bookmarks" to="/bookmarks" class="nav-item" active-class="active">
        <span class="nav-icon-tile tone-warning"><IconStar class-name="nav-icon" :width="15" :height="15" /></span>
        <span class="nav-text">{{ t('bookmarks') }}</span>
        <span v-if="bookmarksCount > 0" class="nav-count">{{ bookmarksCount }}</span>
      </router-link>
    </nav>

    <div class="sidebar-content">
      <div class="sidebar-label">{{ t('logSources') }}</div>
      <nav class="source-nav">
        <ul id="source-tree" class="tree-root">
          <li v-for="rootNode in store.structure" :key="rootNode.name" class="tree-item root">
            <div class="tree-folder" @click.stop="toggleRootFolder(rootNode.name)">
              <IconChevron
                :class-name="'tree-chevron' + (collapsedRoots[rootNode.name] ? '  is-collapsed' : '')"
                :width="12"
                :height="12"
                :stroke-width="3"
              />
              <IconFolder class-name="tree-icon" :width="16" :height="16" />
              <span>{{ rootNode.name }}</span>
            </div>
            <ul v-show="!collapsedRoots[rootNode.name]" class="tree-root">
              <TreeNode :node="rootNode" :current-source-id="store.source.id" :depth="1" />
            </ul>
          </li>
        </ul>
      </nav>
    </div>

    <div class="sidebar-resize-handle" @mousedown.prevent="startResize"></div>
  </aside>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { useLogStore } from '@/stores/useLogStore'
import { useLogBookmarks } from '@/stores/log/useLogBookmarks'
import { useI18n } from '@/i18n/useI18n'
import { useSidebarResize } from '@/composables/useSidebarResize'
import IconLogo from '@/components/icons/IconLogo.vue'
import IconDashboard from '@/components/icons/IconDashboard.vue'
import IconZap from '@/components/icons/IconZap.vue'
import IconSearch from '@/components/icons/IconSearch.vue'
import IconStar from '@/components/icons/IconStar.vue'
import IconChevron from '@/components/icons/IconChevron.vue'
import IconFolder from '@/components/icons/IconFolder.vue'
import TreeNode from '@/components/Sidebar/TreeNode.vue'

const store = useLogStore()
const { bookmarksCount } = useLogBookmarks()
const { t } = useI18n()
const { startResize } = useSidebarResize()
const collapsedRoots = ref<Record<string, boolean>>({})

function toggleRootFolder(name: string): void {
  collapsedRoots.value[name] = !collapsedRoots.value[name]
}
</script>
