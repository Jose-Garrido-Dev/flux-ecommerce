<?php

namespace App\Domain\Finance\Support;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Período de consulta del tablero y los informes. Los límites se calculan en la zona horaria de la tienda
 * (config flux.display_timezone) y se convierten a UTC para consultar la base, que guarda UTC.
 * El fin es exclusivo: [start, end).
 */
final readonly class Period
{
    public const PRESETS = [
        'today' => 'Hoy', 'yesterday' => 'Ayer', 'last_7' => 'Últimos 7 días', 'last_30' => 'Últimos 30 días',
        'this_month' => 'Mes actual', 'last_month' => 'Mes anterior', 'this_year' => 'Año actual', 'custom' => 'Rango personalizado',
    ];

    /** Rango personalizado máximo: más que esto conviene un informe exportado por partes. */
    public const MAX_DAYS = 731;

    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public string $preset = 'custom',
    ) {}

    public static function timezone(): string
    {
        return (string) config('flux.display_timezone', 'America/Santiago');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    public static function preset(string $key): self
    {
        $today = self::now()->startOfDay();

        [$start, $end] = match ($key) {
            'today' => [$today, $today->addDay()],
            'yesterday' => [$today->subDay(), $today],
            'last_7' => [$today->subDays(6), $today->addDay()],
            'last_30' => [$today->subDays(29), $today->addDay()],
            'this_month' => [$today->startOfMonth(), $today->addDay()],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->startOfMonth()],
            'this_year' => [$today->startOfYear(), $today->addDay()],
            'this_week' => [$today->startOfWeek(), $today->addDay()],
            default => throw ValidationException::withMessages(['period' => 'Período no válido.']),
        };

        return new self($start, $end, $key);
    }

    /** Fechas "Y-m-d" inclusivas, tal como las elige la persona. */
    public static function between(?string $from, ?string $to): self
    {
        if (! $from || ! $to) {
            throw ValidationException::withMessages(['from' => 'Elige la fecha de inicio y la de término.']);
        }
        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', substr($from, 0, 10), self::timezone());
            $end = CarbonImmutable::createFromFormat('!Y-m-d', substr($to, 0, 10), self::timezone())->addDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['from' => 'Las fechas no son válidas.']);
        }
        if ($end <= $start) {
            throw ValidationException::withMessages(['to' => 'La fecha de término debe ser igual o posterior a la de inicio.']);
        }
        if ($start->diffInDays($end) > self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'El rango puede tener como máximo dos años.']);
        }

        return new self($start, $end, 'custom');
    }

    /** Desde los filtros del tablero: ['period' => 'last_30'] o ['period' => 'custom', 'from' => …, 'to' => …]. */
    public static function fromFilters(?array $filters, string $default = 'last_30'): self
    {
        $key = $filters['period'] ?? $default;
        if ($key === 'custom') {
            try {
                return self::between($filters['from'] ?? null, $filters['to'] ?? null);
            } catch (ValidationException) {
                return self::preset($default);
            }
        }

        return array_key_exists($key, self::PRESETS) || $key === 'this_week' ? self::preset($key) : self::preset($default);
    }

    /** El período inmediatamente anterior y de la misma duración (para comparar). Mes anterior compara con el mes previo completo. */
    public function previous(): self
    {
        if ($this->preset === 'last_month') {
            return new self($this->start->subMonthNoOverflow(), $this->start, 'previous');
        }
        if ($this->preset === 'this_year') {
            // Mismo tramo del año anterior (1 de enero hasta el mismo día)
            return new self($this->start->subYear(), $this->end->subYear(), 'previous');
        }
        if ($this->preset === 'this_month') {
            return new self($this->start->subMonthNoOverflow(), $this->end->subMonthNoOverflow(), 'previous');
        }
        $days = $this->days();

        return new self($this->start->subDays($days), $this->start, 'previous');
    }

    public function days(): int
    {
        return max(1, (int) round($this->start->diffInDays($this->end)));
    }

    /** Límites en UTC para consultar la base. */
    public function startUtc(): CarbonImmutable
    {
        return $this->start->utc();
    }

    public function endUtc(): CarbonImmutable
    {
        return $this->end->utc();
    }

    /** Agrupación de los gráficos: por día hasta 62 días, si no por mes. */
    public function granularity(): string
    {
        return $this->days() <= 62 ? 'day' : 'month';
    }

    /** Claves de los tramos del gráfico, en orden: "Y-m-d" o "Y-m". @return list<string> */
    public function buckets(): array
    {
        $keys = [];
        $cursor = $this->granularity() === 'day' ? $this->start : $this->start->startOfMonth();
        $step = $this->granularity() === 'day' ? 'addDay' : 'addMonthNoOverflow';
        $format = $this->granularity() === 'day' ? 'Y-m-d' : 'Y-m';
        while ($cursor < $this->end) {
            $keys[] = $cursor->format($format);
            $cursor = $cursor->{$step}();
        }

        return $keys;
    }

    public function bucketOf(\DateTimeInterface $moment): string
    {
        return CarbonImmutable::instance($moment)->setTimezone(self::timezone())
            ->format($this->granularity() === 'day' ? 'Y-m-d' : 'Y-m');
    }

    public static function bucketLabel(string $key): string
    {
        $months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        if (strlen($key) === 7) {
            [$y, $m] = explode('-', $key);

            return $months[(int) $m - 1].' '.$y;
        }
        [$y, $m, $d] = explode('-', $key);

        return (int) $d.' '.$months[(int) $m - 1];
    }

    public function label(): string
    {
        $last = $this->end->subDay();
        $range = $this->start->isSameDay($last)
            ? $this->start->format('d-m-Y')
            : $this->start->format('d-m-Y').' al '.$last->format('d-m-Y');

        return $this->preset !== 'custom' && isset(self::PRESETS[$this->preset])
            ? self::PRESETS[$this->preset].' ('.$range.')'
            : $range;
    }

    /** @return array{from: string, to: string} fechas inclusivas en la zona de la tienda */
    public function toArray(): array
    {
        return ['from' => $this->start->format('Y-m-d'), 'to' => $this->end->subDay()->format('Y-m-d')];
    }
}
