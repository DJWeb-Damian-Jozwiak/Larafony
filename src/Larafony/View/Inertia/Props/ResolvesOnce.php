<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia\Props;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Larafony\Framework\Clock\DurationConverter;
use Time\Duration;
use UnitEnum;

trait ResolvesOnce
{
    private bool $once = false;

    private bool $refresh = false;

    private ?string $key = null;

    private DateTimeInterface|DateInterval|Duration|int|null $until = null;

    public function once(bool $value = true, ?string $as = null, DateTimeInterface|DateInterval|Duration|int|null $until = null): static
    {
        $this->once = $value;

        if ($as !== null) {
            $this->as($as);
        }

        if ($until !== null) {
            $this->until($until);
        }

        return $this;
    }

    /**
     * Custom key the client remembers the prop under (lets several pages share one once-prop)
     */
    public function as(UnitEnum|string $key): static
    {
        $this->key = match (true) {
            $key instanceof \BackedEnum => (string) $key->value,
            $key instanceof UnitEnum => $key->name,
            default => $key,
        };

        return $this;
    }

    /**
     * Force the prop to be resolved again even when the client already has it
     */
    public function fresh(bool $value = true): static
    {
        $this->refresh = $value;

        return $this;
    }

    /**
     * Expire the remembered value: at a point in time, after an interval, or after a number of seconds
     */
    public function until(DateTimeInterface|DateInterval|Duration|int $until): static
    {
        $this->until = $until;

        return $this;
    }

    public function shouldResolveOnce(): bool
    {
        return $this->once;
    }

    public function shouldBeRefreshed(): bool
    {
        return $this->refresh;
    }

    public function getKey(): ?string
    {
        return $this->key;
    }

    public function expiresAt(): ?int
    {
        $until = $this->until;

        if ($until === null) {
            return null;
        }

        $expiresAt = match (true) {
            $until instanceof DateTimeInterface => $until,
            $until instanceof DateInterval => new DateTimeImmutable()->add($until),
            $until instanceof Duration => DurationConverter::shift(new DateTimeImmutable(), $until),
            default => new DateTimeImmutable()->modify("+{$until} seconds"),
        };

        return (int) $expiresAt->format('Uv');
    }
}
