<?php

namespace MeghdadFadaee\LaravelFtpDeploy\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use MeghdadFadaee\LaravelFtpDeploy\Support\Path;

class ExcludeMatcher
{
    /**
     * @return array<int, string>
     */
    public function patterns(mixed $values): array
    {
        return collect(Arr::wrap($values))
            ->flatMap(fn (mixed $value): array => explode(',', (string) $value))
            ->map(fn (string $pattern): string => Path::normalizeRelative($pattern))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $patterns
     */
    public function isExcluded(string $relativePath, array $patterns): bool
    {
        $relativePath = Path::normalizeRelative($relativePath);

        foreach ($patterns as $pattern) {
            if ($relativePath === $pattern || Str::startsWith($relativePath, "{$pattern}/")) {
                return true;
            }

            if (Str::is($pattern, $relativePath) || Str::is("{$pattern}/*", $relativePath)) {
                return true;
            }
        }

        return false;
    }
}
