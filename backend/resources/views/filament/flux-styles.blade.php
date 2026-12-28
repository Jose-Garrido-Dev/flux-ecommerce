{{-- Estilos mínimos para tablas y grillas de las vistas propias del panel (el CSS de Filament no incluye utilidades arbitrarias). --}}
<style>
    .flux-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .flux-table th { text-align: left; font-weight: 500; color: rgb(107 114 128); padding: .5rem 1rem .5rem 0; white-space: nowrap; }
    .flux-table td { padding: .375rem 1rem .375rem 0; border-top: 1px solid rgb(229 231 235 / .7); vertical-align: top; }
    .dark .flux-table td { border-top-color: rgb(255 255 255 / .08); }
    .flux-table .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .flux-table tr.flux-total td { font-weight: 600; border-top: 2px solid rgb(156 163 175); }
    .flux-grid-2 { display: grid; gap: 1.5rem; }
    @media (min-width: 768px) { .flux-grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .flux-scroll { overflow-x: auto; }
    .flux-list > li { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; padding: .5rem 0; border-top: 1px solid rgb(229 231 235 / .7); }
    .flux-list > li:first-child { border-top: 0; }
    .flux-muted { font-size: .75rem; color: rgb(107 114 128); }
    .flux-bar { height: .5rem; border-radius: .25rem; background: rgb(243 244 246); margin-top: .25rem; }
    .flux-bar > div { height: .5rem; border-radius: .25rem; background: rgb(79 70 229); }
</style>
