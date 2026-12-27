<?php

namespace hexa_package_article_campaigns\Discovery;

use Carbon\Carbon;
use hexa_package_article_campaigns\Data\CoverageFocus;
use Illuminate\Support\Collection;

/** How old a candidate story may be, and which candidate a campaign looks at first. */
final class CandidateRanking
{
    /** News lanes accept sources up to this age unless a coverage focus allows older ones. */
    private const NEWS_FRESHNESS_DAYS = 14;

    /** @var array<string, CoverageFocus|null> coverage focus by definition fingerprint, read once */
    private array $focuses = [];

    /**
     * Oldest news source a lane accepts: a coverage focus may fall back to older stories.
     *
     * @param array<string, mixed> $definition
     */
    public function freshnessDays(array $definition): int
    {
        return $this->coverageFocus($definition)?->fallbackDays ?? self::NEWS_FRESHNESS_DAYS;
    }

    /**
     * Categories whose stories do not age, so the freshness limit does not apply to them.
     *
     * @param array<string, mixed> $definition
     * @return array<int, int|string>
     */
    public function evergreenCategoryIds(array $definition): array
    {
        return array_column(array_filter(
            $definition['categories'],
            static fn (array $category): bool => ($category['content_mode'] ?? 'news') === 'evergreen',
        ), 'id');
    }

    /**
     * A coverage focus selects recent stories before older fallback stories,
     * and within each group its preferred publishers in order, newest first.
     * Without a focus the newest-first order is unchanged.
     *
     * @param Collection<int, object> $rows candidates with id, url and published_at
     * @param array<string, mixed> $definition
     * @return Collection<int, object>
     */
    public function prioritize(Collection $rows, array $definition): Collection
    {
        $focus = $this->coverageFocus($definition);
        if ($focus === null) {
            return $rows;
        }

        return $rows->sortBy(static fn (object $row): array => [
            $focus->isRecent($row->published_at ? Carbon::parse($row->published_at) : null) ? 0 : 1,
            $focus->domainRank((string) $row->url),
            -((int) strtotime((string) $row->published_at)),
            (int) $row->id,
        ])->values();
    }

    /** Parsed once per definition, because every candidate of a run asks for it. */
    private function coverageFocus(array $definition): ?CoverageFocus
    {
        $key = (string) ($definition['fingerprint'] ?? '');

        return array_key_exists($key, $this->focuses)
            ? $this->focuses[$key]
            : ($this->focuses[$key] = CoverageFocus::fromDefinition($definition));
    }
}
