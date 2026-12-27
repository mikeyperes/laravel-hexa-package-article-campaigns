<?php

namespace Tests\Unit;

use hexa_package_article_campaigns\Discovery\HomepageCategoryPoolDefinition;
use hexa_package_article_campaigns\Discovery\HomepageCategorySearchPolicy;
use hexa_package_article_campaigns\Discovery\PublicationManifestMapper;
use hexa_package_article_campaigns\Policies\CampaignNegativeTopicMatcher;
use hexa_package_article_campaigns\Policies\CampaignSourceRelevancePolicy;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ManifestCampaignDefinitionTest extends TestCase
{
    public function test_unfamiliar_category_compiles_from_manifest_evidence_without_custom_code(): void
    {
        $definition = $this->map($this->manifest([
            $this->category(71, 'Oceanic Cartography', 'oceanic-cartography', 'Maps ocean currents and seafloor surveys'),
        ], 'Atlas Review', 'Reporting from scientific maps and field surveys.'));

        $this->assertTrue(HomepageCategoryPoolDefinition::isCurrentManifestDefinition($definition));
        $this->assertSame(71, $definition['categories'][0]['id']);
        $this->assertContains('oceanic cartography', $definition['categories'][0]['terms']);
        $this->assertContains('currents', $definition['categories'][0]['terms']);
        $this->assertNotEmpty($definition['categories'][0]['queries']);
        $this->assertFalse($definition['delivery_capabilities']['article_audio']);
        $this->assertFalse(HomepageCategoryPoolDefinition::applySettings([], $definition)['delivery_capabilities']['article_audio']);
    }

    public function test_ambiguous_child_category_uses_parent_url_subject_instead_of_literal_brand_matching(): void
    {
        $category = $this->category(72, 'Plugged In', 'plugged-in');
        $category['url'] = 'https://publication.test/category/podcasts/plugged-in/';
        $definition = $this->map($this->manifest([$category]));
        $lane = $definition['categories'][0];

        // CAMPAIGN-BUG-153: a podcast child is a podcast-format lane.
        $this->assertSame('structural_source_format', $lane['semantic_context']['source']);
        $this->assertSame('podcast', $lane['source_format']);
        $this->assertContains('podcast', $lane['terms']);
        $this->assertNotContains('plugged in', $lane['terms']);
        $this->assertStringNotContainsString('plugged', strtolower(implode(' ', $lane['queries'])));

        $search = new HomepageCategorySearchPolicy();
        $this->assertFalse($search->matches([
            'title' => 'Plugged In Golf Reviews a New Shoe',
            'url' => 'https://pluggedingolf.example/review',
            'text' => str_repeat('Plugged In Golf reviewed the golf shoe and its traction. ', 5),
        ], $lane['terms']));
    }

    public function test_ambiguous_category_without_semantic_context_stops_before_ai(): void
    {
        try {
            $this->map($this->manifest([$this->category(72, 'Plugged In', 'plugged-in')]));
            $this->fail('An ambiguous literal label must not compile without semantic context.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('lacks manifest-derived semantic context', $exception->getMessage());
            $this->assertStringContainsString('No AI was called', $exception->getMessage());
        }
    }

    public function test_plain_standalone_subject_compiles_without_a_curated_vocabulary_entry(): void
    {
        $definition = $this->map($this->manifest([
            $this->category(73, 'Security', 'security'),
        ]));
        $lane = $definition['categories'][0];

        $this->assertSame('manifest_evidence', $lane['semantic_context']['source']);
        $this->assertSame('Security', $lane['semantic_context']['subject']);
        $this->assertContains('security', $lane['terms']);
        $this->assertContains('security news', $lane['queries']);
    }

    /** A focus comes only from the campaign's saved topic (cb5e641, CAMPAIGN-BUG-177), never from a name. */
    public function test_publication_identity_never_creates_a_hidden_niche_focus(): void
    {
        $categories = [
            $this->category(10, 'Business', 'business'),
            $this->category(11, 'Fashion', 'fashion'),
            $this->category(12, 'Politics', 'politics'),
            $this->category(13, 'Travel', 'travel'),
        ];
        $broad = $this->map($this->manifest(
            $categories,
            'Daily Ledger',
            'Independent reporting across business, fashion, politics and travel.',
        ), ['name' => 'Celebrity Wealth Daily']);
        $specialist = $this->map($this->manifest(
            [$this->category(91, 'Business Law', 'business-law')],
            'Court Ledger',
            'A law news publication covering courts, litigation and legal practice.',
        ));

        $this->assertArrayNotHasKey('publication_focus', $broad);
        $this->assertStringNotContainsString('celebrity', strtolower(implode(' ', $broad['categories'][0]['queries'])));
        $this->assertArrayNotHasKey('publication_focus', $specialist);
        $this->assertContains('business law', $specialist['categories'][0]['terms']);
    }

    public function test_generic_section_inherits_specific_homepage_subjects_without_ambiguity_failure(): void
    {
        $pluggedIn = $this->category(12, 'Plugged In', 'plugged-in');
        $pluggedIn['url'] = 'https://publication.test/category/podcasts/plugged-in/';
        $definition = $this->map($this->manifest([
            $this->category(10, 'Business', 'business'),
            $this->category(11, 'Features', 'features'),
            $pluggedIn,
        ]));
        $features = collect($definition['categories'])->firstWhere('name', 'Features');

        $this->assertSame('manifest_evidence', $features['semantic_context']['source']);
        $this->assertSame('Features', $features['semantic_context']['subject']);
        $this->assertContains('business', $features['terms']);
        // CAMPAIGN-BUG-153: a podcast lane is a format, not a site topic.
        $this->assertNotContains('podcast', $features['terms']);
        $this->assertNotContains('plugged in', $features['terms']);
        $this->assertNotEmpty($features['queries']);
    }

    public function test_podcast_lane_pairs_the_medium_with_the_publication_topic(): void
    {
        $pluggedIn = $this->category(632, 'Plugged In', 'plugged-in');
        $pluggedIn['url'] = 'https://publication.test/category/podcasts/plugged-in/';
        $definition = $this->map($this->manifest([
            $this->category(269, 'Technology', 'technology'),
            $this->category(100, 'Blockchain', 'blockchain'),
            $pluggedIn,
            $this->category(120, 'Podcasts', 'podcasts'),
        ]));
        $search = new HomepageCategorySearchPolicy();

        foreach (['Plugged In', 'Podcasts'] as $name) {
            $lane = collect($definition['categories'])->firstWhere('name', $name);
            $this->assertSame('podcast', $lane['source_format'], $name);
            $this->assertSame('podcast', $search->laneSourceFormat($lane), $name);
            $this->assertNotContains('podcast news', $lane['queries'], $name);
            foreach ($lane['queries'] as $query) {
                $this->assertMatchesRegularExpression('/^(technology|blockchain) podcasts?$/', $query, $name);
            }
            $this->assertNotContains('podcast', $lane['context_terms'], $name);
        }

        $gossip = ['title' => 'Mothman gets national spotlight in new Atlas Obscura podcast episode', 'url' => 'https://news.example/mothman'];
        $onTopic = ['title' => 'Blockchain founders explain token audits in a new podcast episode', 'url' => 'https://news.example/blockchain-podcast'];
        $lane = collect($definition['categories'])->firstWhere('name', 'Plugged In');
        $context = $search->sourceFormatContextTerms($lane, $definition['categories']);
        $this->assertFalse($search->matchesSourceFormat($gossip, $lane['terms']) && $search->matches($gossip, $context));
        $this->assertTrue($search->matchesSourceFormat($onTopic, $lane['terms']) && $search->matches($onTopic, $context));
    }

    public function test_facet_lane_pairs_with_the_subject_the_publication_name_declares(): void
    {
        $definition = $this->map($this->manifest([
            $this->category(5328, 'Brands', 'brands'),
            $this->category(5326, 'Golf', 'golf'),
            $this->category(5331, 'Travel', 'travel'),
        ], 'Mens Golf Journal'));
        $lanes = collect($definition['categories'])->keyBy('name');

        foreach (['Brands', 'Travel'] as $name) {
            $this->assertSame(['golf'], $lanes[$name]['anchor_terms'], $name);
            foreach ($lanes[$name]['queries'] as $query) {
                $this->assertStringStartsWith('golf ', $query, $name);
            }
        }
        $this->assertContains('golf brands news', $lanes['Brands']['queries']);
        $this->assertArrayNotHasKey('anchor_terms', $lanes['Golf']);
        $this->assertContains('golf news', $lanes['Golf']['queries']);

        $resolved = [
            'discovery_process' => HomepageCategoryPoolDefinition::TYPE,
            'forced_category' => 'Brands',
            'homepage_pool' => $definition,
        ];
        $policy = new CampaignSourceRelevancePolicy(new CampaignNegativeTopicMatcher());
        $retail = ['title' => 'Vintage Clothing and Y2K Nostalgia Are Reviving Mall Brands', 'url' => 'https://news.test/mall-brands'];
        $golf = ['title' => 'Golf brands bet on hybrid irons as club fitting demand grows', 'url' => 'https://news.test/golf-brands'];
        $this->assertFalse($policy->sourceMatchesHomepageCategory($retail, $resolved, 'Brands'));
        $this->assertTrue($policy->sourceMatchesHomepageCategory($golf, $resolved, 'Brands'));

        $unanchored = collect($this->map($this->manifest([
            $this->category(1, 'Brands', 'brands'),
            $this->category(2, 'Golf', 'golf'),
        ]))['categories'])->firstWhere('name', 'Brands');
        $this->assertArrayNotHasKey('anchor_terms', $unanchored);
        $this->assertContains('brands news', $unanchored['queries']);
    }

    public function test_qualified_child_lane_keeps_its_qualifying_words(): void
    {
        $women = $this->category(19776, 'Women Entrepreneurs', 'women-entrepreneurs');
        $women['url'] = 'https://publication.test/category/entrepreneurship/women-entrepreneurs/';
        $pharma = $this->category(801, 'Pharmaceuticals', 'pharmaceuticals');
        $pharma['url'] = 'https://publication.test/category/healthcare-biotech/pharmaceuticals/';
        $definition = $this->map($this->manifest([
            $this->category(85, 'Leadership', 'leadership'),
            $women,
            $pharma,
        ], 'Grit Daily'));
        $lanes = collect($definition['categories'])->keyBy('name');
        $lane = $lanes['Women Entrepreneurs'];

        $this->assertSame('qualified_child_category', $lane['semantic_context']['source']);
        $this->assertSame(['women', 'woman', 'female'], $lane['qualifier_terms']);
        $this->assertContains('women entrepreneurs news', $lane['queries']);
        foreach ($lane['queries'] as $query) {
            $this->assertStringStartsWith('women ', $query);
        }
        $this->assertSame(['pharmaceuticals', 'pharmaceutical'], $lanes['Pharmaceuticals']['terms']);
        $this->assertArrayNotHasKey('qualifier_terms', $lanes['Pharmaceuticals']);

        $resolved = [
            'discovery_process' => HomepageCategoryPoolDefinition::TYPE,
            'forced_category' => 'Women Entrepreneurs',
            'homepage_pool' => $definition,
        ];
        $policy = new CampaignSourceRelevancePolicy(new CampaignNegativeTopicMatcher());
        foreach ([
            'Senator Heather Gustafson Renews Legislation to Strengthen Small Business Entrepreneurship in Minnesota',
            'Howard H. Stevenson, Pioneer in Entrepreneurship at Harvard Business School, Dies',
        ] as $title) {
            $this->assertFalse($policy->sourceMatchesHomepageCategory(['title' => $title, 'url' => 'https://news.test/a'], $resolved, 'Women Entrepreneurs'), $title);
        }
        $this->assertTrue($policy->sourceMatchesHomepageCategory([
            'title' => 'Female entrepreneurs in Ohio gain a new venture fund',
            'url' => 'https://news.test/b',
        ], $resolved, 'Women Entrepreneurs'));
    }

    public function test_press_release_format_keeps_format_vocabulary_instead_of_inheriting_every_site_topic(): void
    {
        $definition = $this->map($this->manifest([
            $this->category(45, 'Cryptocurrency', 'cryptocurrency', 'Bitcoin, cryptocurrency markets and digital assets.'),
            $this->category(100, 'Blockchain', 'blockchain', 'Blockchain technology, distributed ledgers and token networks.'),
            $this->category(171, 'Press Releases', 'press-releases'),
        ]));
        $pressReleases = collect($definition['categories'])->firstWhere('name', 'Press Releases');

        $this->assertSame('structural_source_format', $pressReleases['semantic_context']['source']);
        $this->assertContains('press release', $pressReleases['terms']);
        $this->assertNotContains('company announcement', $pressReleases['terms']);
        $this->assertNotContains('bitcoin', $pressReleases['terms']);
        $this->assertNotContains('blockchain', $pressReleases['terms']);
        $this->assertSame('press_release', $pressReleases['source_format']);
        $this->assertContains('cryptocurrency', $pressReleases['context_terms']);
        $this->assertContains('blockchain', $pressReleases['context_terms']);
        $this->assertContains('cryptocurrency press releases', $pressReleases['queries']);
        $this->assertContains('blockchain press release', $pressReleases['queries']);
        $this->assertNotContains('press release news', $pressReleases['queries']);
    }

    public function test_press_release_source_requires_release_format_and_publication_subject_evidence(): void
    {
        $definition = $this->map($this->manifest([
            $this->category(45, 'Cryptocurrency', 'cryptocurrency', 'Bitcoin, cryptocurrency markets and digital assets.'),
            $this->category(100, 'Blockchain', 'blockchain', 'Blockchain technology, distributed ledgers and token networks.'),
            $this->category(171, 'Press Releases', 'press-releases'),
        ]));
        $resolved = [
            'discovery_process' => HomepageCategoryPoolDefinition::TYPE,
            'forced_category' => 'Press Releases',
            'homepage_pool' => $definition,
        ];
        $policy = new CampaignSourceRelevancePolicy(new CampaignNegativeTopicMatcher());
        $release = [
            'title' => 'Company Announces New Bitcoin Custody Platform',
            'url' => 'https://company.test/news/bitcoin-custody-platform',
            'text' => str_repeat('The company announced a bitcoin custody platform built on blockchain technology for digital assets. ', 4),
        ];
        $unrelatedRelease = [
            'title' => 'Team Publishes News Release for New Basketball Arena',
            'url' => 'https://wire.test/press-releases/basketball-arena',
            'text' => str_repeat('The press release announces a basketball arena for the sports team and its fans. ', 4),
        ];
        $ordinaryCryptoNews = [
            'title' => 'Bitcoin Markets Expand as Blockchain Adoption Lifts Digital Assets',
            'url' => 'https://news.test/bitcoin-markets',
            'text' => str_repeat('Bitcoin and cryptocurrency markets expanded as blockchain adoption increased demand for digital assets. ', 4),
        ];

        $this->assertTrue($policy->sourceMatchesHomepageCategory($release, $resolved, 'Press Releases'));
        $this->assertFalse($policy->sourceMatchesHomepageCategory($unrelatedRelease, $resolved, 'Press Releases'));
        $this->assertFalse($policy->sourceMatchesHomepageCategory($ordinaryCryptoNews, $resolved, 'Press Releases'));

        $releaseDecision = $policy->resolveHomepageCategory([$release], $resolved);
        $this->assertFalse($releaseDecision['reclassified']);
        $this->assertTrue($releaseDecision['selected_category_supported']);
        $this->assertSame('Press Releases', $releaseDecision['resolved_category']);

        $newsDecision = $policy->resolveHomepageCategory([$ordinaryCryptoNews], $resolved);
        $this->assertTrue($newsDecision['reclassified']);
        $this->assertSame('Cryptocurrency', $newsDecision['resolved_category']);
    }

    public function test_current_definition_fingerprint_ignores_binding_metadata_but_rejects_policy_tampering(): void
    {
        $definition = $this->map($this->manifest([$this->category(10, 'Business', 'business')]));
        $stored = $definition + ['publish_site_id' => 44, 'scanned_at' => '2026-09-19T18:00:00Z'];

        $this->assertTrue(HomepageCategoryPoolDefinition::isCurrentManifestDefinition($stored));
        $stored['categories'][0]['terms'][] = 'unreviewed override';
        $this->assertFalse(HomepageCategoryPoolDefinition::isCurrentManifestDefinition($stored));
        $this->assertFalse(HomepageCategoryPoolDefinition::isUsableManifestDefinition($stored));

        $legacy = array_diff_key($definition, ['definition_version' => true, 'policy_version' => true]);
        $legacy['version'] = 1;
        $this->assertTrue(HomepageCategoryPoolDefinition::isUsableManifestDefinition($legacy));
        $this->assertFalse(HomepageCategoryPoolDefinition::isCurrentManifestDefinition($legacy));

        $oldVersioned = $definition;
        $oldVersioned['definition_version'] = 2;
        $oldVersioned['policy_version'] = 'manifest-homepage-v2';
        unset($oldVersioned['categories'][0]['semantic_context']);
        $this->assertFalse(HomepageCategoryPoolDefinition::isUsableManifestDefinition($oldVersioned));
    }

    public function test_complete_source_is_reclassified_before_lane_rejection_and_unrelated_companion_is_removed(): void
    {
        $definition = $this->map($this->manifest([
            $this->category(
                1496,
                'Travel',
                'travel',
                'Tourism, airlines, hotels, travel packages and destinations.',
            ),
            $this->category(
                9542,
                'Politics',
                'politics',
                'Government, legislature, public policy, state budget and public funds.',
            ),
        ]));
        $sources = [
            [
                'title' => 'Governor and Legislature Clash Over State Budget and Public School Funds',
                'text' => str_repeat('The governor and Legislature debated government spending, public policy, state budget allocations and public funds. ', 4),
            ],
            [
                'title' => 'Airlines Add Hotels to Mediterranean Travel Packages',
                'text' => str_repeat('Travel operators said tourism demand supports airlines, hotels and beach destinations. ', 5),
            ],
        ];
        $policy = new CampaignSourceRelevancePolicy(new CampaignNegativeTopicMatcher());
        $decision = $policy->resolveAndFilterHomepageSources($sources, [
            'discovery_process' => HomepageCategoryPoolDefinition::TYPE,
            'forced_category' => 'Travel',
            'homepage_pool' => $definition,
        ]);

        $this->assertTrue($decision['reclassified']);
        $this->assertSame('Politics', $decision['resolved_category']);
        $this->assertSame(9542, $decision['resolved_category_id']);
        $this->assertCount(1, $decision['accepted_sources']);
        $this->assertCount(1, $decision['rejected_sources']);
        $this->assertSame('different_manifest_category', $decision['rejected_sources'][0]['reason']);
    }

    public function test_partial_collection_is_rejected_before_an_application_can_start_generation(): void
    {
        $manifest = $this->manifest([$this->category(10, 'Business', 'business')]);
        $manifest['homepage']['collection_status'] = 'partial';
        // Exact SMP Publication Integration 2.0.9 warning-object schema.
        $manifest['homepage']['collection_warnings'] = [[
            'code' => 'query_scope_not_statically_resolved',
            'message' => 'No positive category restriction could be resolved from this query widget; runtime results may contain additional categories.',
            'elementor_id' => '50e0f07',
            'widget_type' => 'loop-grid',
            'template_id' => 0,
            'template_chain' => [],
            'context' => [],
        ], [
            'code' => 'unsupported_taxonomy_operator',
            'message' => 'A taxonomy clause uses an operator the manifest collector cannot interpret.',
            'elementor_id' => 'unsupported-operator',
            'widget_type' => 'posts',
            'template_id' => 0,
            'template_chain' => [],
            'context' => ['taxonomy' => 'category', 'operator' => 'XOR'],
        ]];
        $manifest = $this->fingerprint($manifest);
        try {
            $this->mapper()->map($manifest, 'https://publication.test/');
            $this->fail('A partial manifest must be rejected before an application adapter can spend.');
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
            $this->assertStringContainsString('collection is partial', $message);
            $this->assertStringContainsString('query_scope_not_statically_resolved', $message);
            $this->assertStringContainsString('"widget_type":"loop-grid"', $message);
            $this->assertStringContainsString('"operator":"XOR"', $message);
            $this->assertStringContainsString('No AI was called', $message);
        }
    }

    public function test_resolved_query_widget_without_category_terms_does_not_invalidate_other_evidence(): void
    {
        $manifest = $this->manifest([
            $this->category(10, 'Business', 'business'),
        ]);
        $manifest['homepage']['query_widgets'][] = [
            'elementor_id' => 'resolved-empty-widget',
            'widget_type' => 'loop-grid',
            'section' => 'Press Releases',
            'categories' => [],
            'category_source' => 'native_query_results',
            'native_query' => [
                'attempted' => true,
                'resolved' => true,
                'provider' => 'elementor_pro',
                'post_count' => 24,
                'result_limit' => 50,
            ],
            'warnings' => [],
        ];
        $manifest['homepage']['query_widgets'][] = [
            'elementor_id' => 'resolved-empty-query-builder-widget',
            'widget_type' => 'jet-listing-grid',
            'section' => 'Press Releases',
            'categories' => [],
            'category_source' => 'native_query_results',
            'native_query' => [
                'attempted' => true,
                'resolved' => true,
                'provider' => 'jet_engine_query_builder',
                'post_count' => 10,
                'result_limit' => 50,
            ],
            'warnings' => [],
        ];

        $definition = $this->map($manifest);

        $this->assertSame([10], array_column($definition['categories'], 'id'));
        $this->assertSame('Business', $definition['categories'][0]['name']);

        $manifest['homepage']['query_widgets'][2]['native_query']['resolved'] = false;
        try {
            $this->map($manifest);
            $this->fail('An unresolved empty-category widget must not be ignored.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString(
                'an Elementor query widget is incomplete or incompatible',
                $exception->getMessage(),
            );
        }
    }

    /** @param array<string, mixed> $editorial */
    private function map(array $manifest, array $editorial = []): array
    {
        return $this->mapper()->map(
            $this->fingerprint($manifest),
            'https://publication.test/',
            'https://publication.test/wp-json/smpi/v1/publication-manifest',
            $editorial,
        );
    }

    private function mapper(): PublicationManifestMapper
    {
        return new PublicationManifestMapper(new HomepageCategorySearchPolicy());
    }

    /** @param array<int, array<string, mixed>> $categories */
    private function manifest(
        array $categories,
        string $name = 'Publication Test',
        string $description = 'Independent publication reporting across its homepage sections.',
    ): array {
        return [
            'api_version' => 1,
            'plugin' => [
                'name' => 'SMP Publication Integration',
                'slug' => 'smp-publication-integration',
                'namespace' => 'smpi/v1',
                'version' => '2.0.6',
            ],
            'publication' => [
                'name' => $name,
                'url' => 'https://publication.test/',
                'description' => $description,
                'visibility' => 'public',
            ],
            'homepage' => [
                'url' => 'https://publication.test/',
                'title' => $name,
                'builder' => 'elementor',
                'content_source' => '_elementor_data',
                'page_id' => 10,
                'sections' => [],
                'collection_status' => 'complete',
                'collection_warnings' => [],
                'categories' => $categories,
                'campaign_categories' => $categories,
                'query_widgets' => array_map(static fn (array $category): array => [
                    'elementor_id' => $category['sources'][0]['elementor_id'],
                    'widget_type' => $category['sources'][0]['widget_type'],
                    'categories' => [array_diff_key($category, ['sources' => true])],
                ], $categories),
            ],
            'taxonomies' => [
                'categories' => array_map(
                    static fn (array $category): array => array_diff_key($category, ['sources' => true]),
                    $categories,
                ),
            ],
            'publishing_requirements' => [
                'default_category_id' => 999,
                'taxonomies' => ['category', 'post_tag'],
            ],
            'schema' => ['article_type_taxonomy' => 'category'],
            'delivery_capabilities' => [
                'rest_api' => true,
                'categories' => true,
                'article_audio' => false,
                'public_manifest' => [
                    'namespace' => 'smpi/v1',
                    'route' => '/publication-manifest',
                    'version' => 1,
                ],
            ],
            'meta' => ['generated_at' => '2026-09-19T18:00:00Z'],
        ];
    }

    /** @return array<string, mixed> */
    private function category(int $id, string $name, string $slug, string $description = ''): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'slug' => $slug,
            'description' => $description,
            'url' => 'https://publication.test/category/'.$slug.'/',
            'sources' => [[
                'elementor_id' => 'widget-'.$id,
                'widget_type' => 'posts',
                'section' => $name,
            ]],
            'campaign_policy' => ['status' => 'eligible'],
        ];
    }

    /** @param array<string, mixed> $manifest */
    private function fingerprint(array $manifest): array
    {
        unset($manifest['meta']['fingerprint']);
        $payload = $manifest;
        unset($payload['meta']['generated_at']);
        $manifest['meta']['fingerprint'] = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return $manifest;
    }
}
