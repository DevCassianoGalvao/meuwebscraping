<div x-show="resultado(c)" class="mt-4 flex gap-2 rounded-lg border p-3 text-sm" role="status"
     :class="resultado(c)?.ok ? 'border-ok/30 bg-ok/10' : 'border-danger/30 bg-danger/10'">
    <i x-icon="resultado(c)?.ok ? 'circle-check' : 'circle-x'" class="mt-0.5" :class="resultado(c)?.ok ? 'text-ok' : 'text-danger'"></i>
    <span class="min-w-0 break-words whitespace-pre-line" x-text="resultado(c)?.texto"></span>
</div>
