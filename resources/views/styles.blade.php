{{-- Base look for any theme, light or dark, from Filament's own grey scale. :where() keeps it at zero
     specificity so a theme's rules (the Slate theme's) always win, whatever order the styles load in. --}}
<style>
    :where(.dutc-qa-head-icon, .dutc-qa-icon.dutc-qa-folder, .dutc-qa-unstar) { color: rgb(255 197 61); }
    :where(.dutc-qa-head-icon, .dutc-qa-icon) { width: 16px; height: 16px; flex: none; }
    :where(.dutc-folder-tree, .dutc-quick-access) { padding: 0; }
    :where(.dutc-qa) { overflow: hidden; border-radius: 12px; padding-bottom: 8px; background: white; box-shadow: 0 0 0 1px rgb(0 0 0 / .05); }
    :where(.dark .dutc-qa) { background: var(--gray-900); box-shadow: 0 0 0 1px rgb(255 255 255 / .1); }
    :where(.dutc-qa-head) { display: flex; align-items: center; gap: 8px; height: 48px; padding: 0 16px; font-size: 13px; font-weight: 500; }
    :where(.dutc-qa-clear) { margin-left: auto; font-size: 12px; color: var(--gray-500); }
    :where(.dutc-qa-item) { display: flex; align-items: center; gap: 8px; padding: 0 16px; }
    :where(.dutc-qa-item:hover) { background: var(--gray-50); }
    :where(.dark .dutc-qa-item:hover) { background: rgb(255 255 255 / .05); }
    :where(.dutc-qa-link, .dutc-tree-link) { display: flex; min-width: 0; align-items: center; gap: 8px; height: 28px; font-size: 13px; }
    :where(.dutc-qa-link) { flex: 1; gap: 10px; height: 36px; }
    :where(.dutc-qa-link > span, .dutc-tree-link > span) { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    :where(.dutc-tree-link:hover) { text-decoration: underline; }
    :where(.dutc-qa-icon, .dutc-tree-toggle) { color: var(--gray-400); }
    :where(.dutc-qa-unstar) { display: grid; place-items: center; width: 24px; height: 24px; }
    :where(.dutc-qa-unstar .fi-icon) { width: 14px; height: 14px; }
    :where(.dutc-qa-empty) { padding: 12px 16px 4px; font-size: 12px; color: var(--gray-500); }
    :where(.dutc-tree) { margin: 0; padding: 0 0 0 12px; list-style: none; }
    :where(.dutc-qa > .dutc-tree) { max-height: 360px; overflow-y: auto; padding: 4px 8px 0; }
    :where(.dutc-tree-row) { display: flex; align-items: center; gap: 2px; }
    :where(.dutc-tree-toggle) { display: grid; place-items: center; width: 24px; height: 28px; flex: none; }
    /* Keyboard users can see where they are. */
    :where(.dutc-qa-unstar, .dutc-qa-clear, .dutc-qa-link, .dutc-tree-toggle, .dutc-tree-link):focus-visible { outline: 2px solid var(--primary-500); outline-offset: 2px; border-radius: 4px; }
    :where(.dutc-tree-toggle .fi-icon) { width: 12px; height: 12px; }
</style>
