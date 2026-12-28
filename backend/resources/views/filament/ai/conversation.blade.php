@php($tz = config('flux.display_timezone'))
<ul class="flux-list">
    @foreach ($messages as $m)
        <li style="display:block">
            <div class="flux-muted">{{ $m->role === 'user' ? 'Comprador' : 'Asistente' }} · {{ $m->created_at?->timezone($tz)->format('d-m-Y H:i') }}
                @if ($m->tool_calls)
                    · Consultó: {{ collect($m->tool_calls)->map(fn ($t) => (\App\Domain\Ai\Models\AiSetting::TOOLS[$t['name']] ?? $t['name']).(($t['ok'] ?? true) ? '' : ' (rechazada)'))->implode(', ') }}
                @endif
            </div>
            <div class="text-sm" style="white-space:pre-line">{{ $m->content }}</div>
        </li>
    @endforeach
</ul>
@if ($messages->isEmpty())<p class="flux-muted">Sin mensajes.</p>@endif
