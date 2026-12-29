<style>
    body { margin: 16px 16px 120px; }
    table { margin: 0 auto; }
    .po-edit:empty { display: inline-block; min-width: 14px; min-height: 14px; }
    .po-edit { padding: 0 2px; border-radius: 3px; outline: 1px dashed #93c5fd; cursor: text; text-align: inherit; }
    .po-edit:hover { background: #dbeafe; }
    .po-edit:focus { background: #fff; outline: 2px solid #2563eb; }
    .po-edit.po-changed { background: #fef3c7; outline-color: #f59e0b; }
    .po-edit:empty::before { content: '(' attr(data-hint) ')'; color: #9ca3af; font-style: italic; font-weight: normal; }
    .po-token { background: #e5e7eb; color: #374151; border-radius: 3px; padding: 0 3px; cursor: default; }
    tr.po-active > td { box-shadow: inset 0 0 0 9999px rgba(219, 234, 254, .45); }
    @can('update', \App\Models\Setting::class)
    .po-banner { cursor: pointer; outline: 1px dashed #93c5fd; outline-offset: 2px; }
    .po-banner:hover { outline: 2px solid #2563eb; opacity: .75; }
    body.po-clean .po-banner { outline: none; }
    @endcan
    #po-tools { position: absolute; z-index: 10; display: none; align-items: center; gap: 4px; padding: 5px; background: #1f2937; border-radius: 8px; box-shadow: 0 4px 12px rgba(0, 0, 0, .3); font: 12px Arial, sans-serif; white-space: nowrap; }
    #po-tools button, #po-tools select { font: inherit; height: 26px; border: 0; border-radius: 5px; background: #374151; color: #fff; padding: 0 8px; cursor: pointer; }
    #po-tools button:hover, #po-tools select:hover { background: #4b5563; }
    #po-tools button[data-act="delete"] { background: #b91c1c; }
    #po-tools label { color: #fff; display: flex; align-items: center; gap: 3px; padding: 0 4px; cursor: pointer; }
    body.po-clean .po-edit { outline-color: transparent; background: none; }
    body.po-clean .po-edit:empty::before { content: ''; }
    body.po-clean #po-tools { display: none !important; }
    body.po-clean tr.po-active > td { box-shadow: none; }
    body.po-clean .po-token { background: none; padding: 0; color: inherit; }
</style>
