<?php

namespace hexa_package_article_campaigns\Policies;

use Carbon\Carbon;
use hexa_package_article_campaigns\Data\SourceClassification;
use hexa_package_article_campaigns\Discovery\CandidateRanking;
use hexa_package_article_campaigns\Discovery\HomepageCategorySearchPolicy;

/** Why a campaign may not use a candidate story in one of its sections, as a short code, or null when it may. */
final class CandidateRejectionPolicy
{
    /** The word rules, excluded topics and age limit are each owned elsewhere in this package. */
    public function __construct(
        private readonly HomepageCategorySearchPolicy $searchPolicy,
        private readonly CampaignNegativeTopicMatcher $negativeTopics,
        private readonly CandidateRanking $ranking,
    ) {
    }

    /**
     * The section whose date rule is loosest: an evergreen one when there is any. A story
     * refused even here is refused in every section, so it need not be read.
     *
     * @param array<int, array<string, mixed>> $categories
     * @return array<string, mixed>
     */
    public function loosestCategory(array $categories): array
    {
        foreach ($categories as $category) {
            if (($category['content_mode'] ?? 'news') === 'evergreen') {
                return $category;
            }
        }

        return $categories[0] ?? [];
    }

    /**
     * Structural, freshness and excluded-topic checks; no model and no word rules.
     *
     * @param array<string, mixed> $candidate url, title, published_at and any text
     * @param array<string, mixed> $category the section the story would go in
     * @param array<int, string> $excludedTopics
     * @param array<string, mixed> $definition
     * @param bool $listingPage whether the application recognizes the address as a list of stories
     */
    public function basic(array $candidate, array $category, array $excludedTopics, array $definition, bool $listingPage): ?string
    {
        $url = (string) ($candidate['url'] ?? '');
        if (! filter_var($url, FILTER_VALIDATE_URL) || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) || $listingPage) {
            return 'invalid_or_listing_url';
        }
        // Rolling coverage contains several evolving events, not one source
        // article. Recheck cached candidates here as well as new search results.
        $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));
        $title = (string) ($candidate['title'] ?? '');
        if (preg_match('~/(?:live(?:/|$)|live[-_]?blogs?(?:/|[-_.]|$)|live[-_]?updates(?:/|[-_.]|$))~i', $path)
            || preg_match('/\blive[\s-]+(?:blogs?|updates|coverage)\b|\bas it happened\b|\blive\s*:/i', $title)) {
            return 'rolling_live_coverage';
        }
        $hostKey = static fn (string $value): string => preg_replace('/^www\./', '', strtolower((string) parse_url($value, PHP_URL_HOST)));
        if ($hostKey($url) === $hostKey($definition['homepage_url'])) {
            return 'own_publication';
        }
        if (trim((string) ($candidate['title'] ?? '')) === '') {
            return 'missing_title';
        }
        try {
            $date = empty($candidate['published_at']) ? null : Carbon::parse($candidate['published_at']);
        } catch (\Throwable) {
            $date = null;
        }
        $evergreen = ($category['content_mode'] ?? 'news') === 'evergreen';
        if ((! $evergreen && ($date === null || $date->lt(Carbon::now()->subDays($this->ranking->freshnessDays($definition)))))
            || ($date === null && ! empty($candidate['published_at']))
            || ($date !== null && $date->gt(Carbon::now()->addHours(6)))) {
            return 'missing_or_stale_date';
        }
        if ($this->negativeTopics->matchArticle($candidate, $excludedTopics) !== null) {
            return 'negative_topic';
        }

        return null;
    }

    /**
     * What a story's saved verdict means for one section.
     *
     * @param array<string, mixed> $category
     */
    public function byVerdict(SourceClassification $verdict, array $category): ?string
    {
        return match (true) {
            ! $verdict->fitsPublication => 'publication_fit_rejected',
            ! $verdict->accepts((string) ($category['name'] ?? '')) => 'category_mismatch',
            default => null,
        };
    }

    /**
     * Word matching, only for a stored story that has no saved verdict.
     *
     * @param array<string, mixed> $candidate
     * @param array<string, mixed> $category
     * @param array<string, mixed> $definition
     */
    public function byWords(array $candidate, array $category, array $definition): ?string
    {
        if (! $this->searchPolicy->matchesPublicationFocus($candidate, $definition)) {
            return 'publication_focus_mismatch';
        }
        // CRITICAL — see the Publish application’s BUGLOG.md CAMPAIGN-BUG-153. A podcast child lane such as
        // /category/podcasts/plugged-in/ must also match the publication's
        // topic; the bare word "podcast" admitted gossip and politics episodes.
        $sourceFormat = $this->searchPolicy->laneSourceFormat($category);
        if ($sourceFormat !== null) {
            if (! $this->searchPolicy->matchesSourceFormat($candidate, (array) ($category['terms'] ?? []))) {
                return 'source_format_mismatch';
            }
            $contextTerms = $this->searchPolicy->sourceFormatContextTerms(
                $category,
                (array) ($definition['categories'] ?? []),
            );
            if ($contextTerms === [] || ! $this->searchPolicy->matches($candidate, $contextTerms)) {
                return 'publication_subject_mismatch';
            }
        } elseif (! $this->searchPolicy->matches($candidate, (array) ($category['terms'] ?? []))) {
            return 'category_mismatch';
        } elseif (($anchorTerms = $this->searchPolicy->laneAnchorTerms($category)) !== []
            && ! $this->searchPolicy->matches($candidate, $anchorTerms)) {
            // CRITICAL — see the Publish application’s BUGLOG.md CAMPAIGN-BUG-158. A facet lane ("Brands"
            // on a golf publication) also requires the publication's core
            // subject; the bare word "brands" admitted retail and water stories.
            return 'publication_subject_mismatch';
        } elseif (($qualifierTerms = $this->searchPolicy->laneQualifierTerms($category)) !== []
            && ! $this->searchPolicy->matches($candidate, $qualifierTerms)) {
            // CRITICAL — see the Publish application’s BUGLOG.md CAMPAIGN-BUG-159. A qualified child lane
            // ("Women Entrepreneurs") also requires its qualifying words; the
            // parent word "entrepreneurship" admitted general business stories.
            return 'category_qualifier_mismatch';
        }
        // A sector/company mention does not turn a stock recommendation into
        // fashion, travel, health, or other non-financial editorial coverage.
        $financialSection = preg_match('/business|financ|econom|invest|market|entrepreneur|trending|news/i', (string) ($category['name'] ?? '')) === 1;
        if (! $financialSection && preg_match('/\b(?:NASDAQ|NYSE|stock|stocks|dividend|earnings|EBITDA|price target|buy rating)\b/i', (string) ($candidate['title'] ?? ''))) {
            return 'financial_analysis_outside_financial_category';
        }

        return null;
    }
}
