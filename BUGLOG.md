# Campaign Bug Log — laravel-hexa-package-article-campaigns

## CAMPAIGN-BUG-247: Format-only categories rejected explicitly scoped reporting

- **Severity:** High
- **Status:** Patched 2026-11-01 23:15:16 EST.
- **Symptom:** Daily campaigns 56 and 63 rejected every source under rule 13 because their approved categories contain only Features and Press Release.
- **Impact:** Four requested articles could not proceed even though saved campaign instructions define their editorial subjects.
- **Root cause:** The shared checklist required a topical category unconditionally, contradicting the supplied campaign focus for format-only taxonomies.
- **Patch:** Both batch screening and single-source classification receive one conditional scope note, using the existing generic/source-format policy. Only a taxonomy with no topical category and a supplied focus receives it. The judge must identify a positive subject in that focus and a substantive story match; names and exclusions alone remain insufficient. Mixed/topical taxonomies still require their topical category.
- **Guard:** SourceClassificationPrompt::categoryScopeNote and StoryChecklist rules 11/13 preserve exact category allowlisting, explicit subject scope, promotion/reprinted-release exclusions and every other checklist rule. Search/manifest/qualified-child semantics from CAMPAIGN-BUG-153/158/159/177 are unchanged.

## CAMPAIGN-BUG-177 — Saved campaign scope was discarded before source searches and screening

- **Severity:** High
- **Status:** Patched 2026-10-04 13:59:01 EST; production source publication recorded by the release commit.
- **Symptom:** Campaign 60 stored blockchain, Web3, crypto infrastructure, tokenization, DeFi, regulation and institutional digital-asset news, yet its Finance searches were unqualified and its screening focus was empty. Fifteen configured variants were truncated to twelve before the consuming app checked cooldowns.
- **Impact:** Relevant searches were unreachable during cooldowns and candidate screening did not apply the campaign's saved scope.
- **Root cause:** PublicationManifestMapper explicitly discarded campaignEditorial; CampaignDefinitionCompiler considered only publication identity; the planner could not enumerate a complete plan for an I/O owner to filter.
- **Patch:** Optional saved topic and source instructions compile into publication_focus without replacing validated manifest categories. The topic's comma/semicolon-delimited subjects qualify existing lane searches; the same label/instructions are used by screening and extracted-source classification and participate in the existing fingerprint/cache binding. An absent topic preserves broad publication behavior and an explicit CoverageFocus retains precedence. A null planner limit enumerates the definition, letting the app enforce its execution budget after cooldowns. Subsequent scope edits trigger a rescan in the app adapter.
- **Guard:** CRITICAL marker in CampaignDefinitionCompiler::campaignFocus; retain manifest identity/taxonomy checks, explicit CoverageFocus precedence, format/core/qualified-child guards (CAMPAIGN-BUG-153/158/159), and the article contract's sole ownership of writing rules (CAMPAIGN-BUG-141). Saved source instructions are classification scope, not an extra writer prompt. No tests or validators were run.

## CAMPAIGN-BUG-159 — Qualified child lanes searched only their parent's subject

- **Severity:** High
- **Status:** Fixed in laravel-hexa-package-article-campaigns 1.4.7 and laravel-hexa-app-publish 18.33.14, 2026-09-30 18:25:00 EST.
- **Symptom:** Grit Daily (campaign 58) daily queue DQ-20260930-0001 item 41:
  the "Women Entrepreneurs" lane (`/category/entrepreneurship/women-entrepreneurs/`)
  compiled terms `["entrepreneurship"]` and queries "entrepreneurship news",
  "entrepreneurship industry developments" and "entrepreneurship research
  innovation". Two consecutive slots drew a Minnesota Senate small-business
  bill (article 8061, op 7611) and a Harvard Business School obituary
  (article 8062, op 7612); the writer declined both as not women-entrepreneur
  stories.
- **Impact:** Every child category whose label is its own subject lost it.
  Qualified children ("Women Entrepreneurs") searched and word-matched the
  bare parent, and one-word children collapsed into the parent phrase
  (campaign 64: "Pharmaceuticals" searched "healthcare biotech news",
  "Startups" searched "business leadership news"). With the pool classifier
  unavailable (CAMPAIGN-BUG-147/158), the word fallback admitted any parent-
  subject story and each retry was wasted.
- **Root cause:** CAMPAIGN-BUG-048 made `CampaignDefinitionCompiler::categorySubject()`
  prefer the parent category URL subject for every child without curated
  vocabulary. The vocabulary is now empty, so every child label, including an
  unambiguous one, was replaced by its parent subject; "Plugged In"-style show
  names were the only labels that needed that.
- **Patch:** `CampaignDefinitionCompiler::childSubject()` runs before the
  parent fallback. `HomepageCategorySearchPolicy::childLabelParts()` splits a
  standalone child label into words that restate the parent (shared stem:
  "entrepreneurs"/"entrepreneurship") and qualifying words ("women"). A
  qualified child stores `qualifier_terms` (the word, its singular and
  `qualifier_synonyms`: "women", "woman", "female"), searches only phrases
  that keep the qualifier ("women entrepreneurs news", "women
  entrepreneurship news"; `phraseKey()` removes duplicates) and records
  `semantic_context.source = qualified_child_category`. A one-word child
  compiles its own word. Other multi-word labels and podcast children keep
  the parent or format subject as before. Both word fallbacks
  (`CampaignSourceRelevancePolicy` and the app's
  `CampaignSourcePoolService::candidateRejection()`, reason
  `category_qualifier_mismatch`) require `laneQualifierTerms()`. A qualified
  child is never a publication core lane (CAMPAIGN-BUG-158). Existing
  campaigns take the change on a manifest rescan; campaign 58 was rescanned.
  Campaigns 62 ("AI") and 64 (Pharmaceuticals, Startups, Leadership) take
  their own subjects on their next rescan.
- **Guard:** `CRITICAL — see BUGLOG.md CAMPAIGN-BUG-159` in
  `resources/category-semantics.php`,
  `CampaignDefinitionCompiler::childSubject()` and `compileCategories()`,
  `HomepageCategorySearchPolicy::laneQualifierTerms()`,
  `CampaignSourceRelevancePolicy::lexicalSourceMatchesHomepageCategory()` and
  the app's `CampaignSourcePoolService::candidateRejection()`;
  `ManifestCampaignDefinitionTest::test_qualified_child_lane_keeps_its_qualifying_words`.

---

## CAMPAIGN-BUG-158 — Facet lanes searched the bare facet, not the publication's subject

- **Severity:** High
- **Status:** Fixed in laravel-hexa-package-article-campaigns 1.4.6 and laravel-hexa-app-publish 18.33.13, 2026-09-30 17:35:37 EST.
- **Symptom:** Mens Golf Journal (campaign 73) daily queue DQ-20260930-0001
  item 35 failed five times on 2026-09-30. Every slot landed in the "Brands"
  lane, whose compiled queries were "brands news" and "brand news", and drew
  mall retail (article 8049), Primo bottled water (8050), a PR Newswire
  self-promotion (8051), a laundry brand (8052) and ethical fashion (8053);
  the writer declined each. Its "Travel" lane searched "travel news".
- **Impact:** On any publication whose name declares a subject ("Golf",
  "Sports", "Game"), every other homepage lane searched and word-matched its
  bare facet, so the pool filled with stories outside the publication's
  subject whenever the pre-spend classifier (CAMPAIGN-BUG-147) could not
  answer, and each retry of the slot was wasted. The classifier has returned
  nothing since 2026-09-27 because the Anthropic API credit is exhausted.
- **Root cause:** `CampaignDefinitionCompiler::compileCategories()` compiled
  each non-generic lane from its own name only. Only generic and source-format
  lanes (CAMPAIGN-BUG-153) were paired with the publication, and only a
  configured focus profile prefixed queries; none is configured, so "Brands"
  on a golf publication meant any brand. The word fallback in
  `CampaignSourceRelevancePolicy` and the app's
  `CampaignSourcePoolService::candidateRejection()` required only the lane's
  own terms.
- **Patch:** A topical lane whose terms the publication name names as a whole
  word is the publication's core subject
  (`HomepageCategorySearchPolicy::namesSubject()`). When no focus profile
  applies, every other non-format lane stores `anchor_terms` (the core terms)
  and its queries are prefixed with the core subject unless they already name
  it ("golf brands news", "golf travel news"; "golf news" is unchanged);
  source-format lanes pair with the core subject instead of every facet. Both
  word fallbacks require a lane's `anchor_terms`
  (`HomepageCategorySearchPolicy::laneAnchorTerms()`). A publication whose
  name names no lane compiles exactly as before. Existing campaigns take the
  change on a manifest rescan (`publish:campaign-pool <id> --configure`);
  campaign 73 was rescanned. Game Tech Daily (67) and Sports Tech Today (70)
  also name a lane and take anchored queries on their next rescan.
- **Guard:** `CRITICAL — see BUGLOG.md CAMPAIGN-BUG-158` in
  `CampaignDefinitionCompiler::compileCategories()`,
  `HomepageCategorySearchPolicy::laneAnchorTerms()`,
  `CampaignSourceRelevancePolicy::lexicalSourceMatchesHomepageCategory()` and
  the app's `CampaignSourcePoolService::candidateRejection()`;
  `ManifestCampaignDefinitionTest::test_facet_lane_pairs_with_the_subject_the_publication_name_declares`.

---

## CAMPAIGN-BUG-153 — Podcast lanes searched the bare medium, not the publication topic

- **Severity:** High
- **Status:** Fixed in laravel-hexa-package-article-campaigns 1.4.5 and laravel-hexa-app-publish 18.33.7, 2026-09-30 14:32:09 EST.
- **Symptom:** Smartech Daily (campaign 59) queue item 19 failed five times on
  2026-09-30. The "Plugged In" lane (`/category/podcasts/plugged-in/`) drew
  celebrity gossip (article 8017), a TV recap podcast (8018), a Gaza media
  interview (8019) and a Mothman podcast (8020) from queries such as
  "podcast conversation news"; the writer declined each. BlockTelegraph
  (campaign 60) "Podcasts" searched "podcasts news" and pulled any podcast story.
- **Impact:** A publication's podcast section filled its pool with off-topic
  stories whenever the pre-spend classifier (CAMPAIGN-BUG-147) could not
  answer, and wasted every retry of the slot. The fifth attempt (8021) drew
  military "security" news through a stale Security lane compiled from an
  older manifest.
- **Root cause:** A podcast names a medium, not a subject. CAMPAIGN-BUG-048
  compiled the Plugged In child into its parent's word "podcasts", and the
  compiler, the pool's word fallback and the relevance fallback resolved a
  lane's source format by its own name only, so neither lane was paired with
  the publication's topic. The pool classifier has returned nothing since
  2026-09-27 because the Anthropic API credit balance is exhausted, so every
  candidate went through that fallback.
- **Patch:** `podcast` is a structural source format like `press_release`.
  `HomepageCategorySearchPolicy::laneSourceFormat()` resolves a lane's format
  from its stored `source_format`, its name or the nearest parent section in
  its category URL. The compiler, `sourceFormatContextTerms()`,
  `resolveDominantCategory()`, `CampaignSourceRelevancePolicy` and the app's
  `CampaignSourcePoolService::candidateRejection()` use it, so a podcast lane
  searches "technology podcast", "blockchain podcasts" and similar, and its
  word fallback requires both a podcast term and a sibling topic term. Podcast
  lanes no longer feed their medium into the Features or Press Release
  context. Existing campaigns take the new queries on a manifest rescan; their
  word fallback applies the pairing immediately.
- **Guard:** `CRITICAL — see BUGLOG.md CAMPAIGN-BUG-153` in
  `resources/category-semantics.php`,
  `HomepageCategorySearchPolicy::laneSourceFormat()`,
  `CampaignDefinitionCompiler::compileCategories()` and the app's
  `CampaignSourcePoolService::candidateRejection()`;
  `ManifestCampaignDefinitionTest::test_podcast_lane_pairs_the_medium_with_the_publication_topic`.

---

## CAMPAIGN-BUG-147 — The source pool still chose categories by title words

- **Severity:** High
- **Status:** Fixed in laravel-hexa-app-publish 18.30.4 and laravel-hexa-package-article-campaigns 1.4.4, 2026-09-27 21:38:32 EST.
- **Symptom:** A campaign-58 pool refresh rejected 38 of 58 category checks with
  `category_mismatch`, `publication_subject_mismatch` or
  `source_format_mismatch`, decided by whether a title contained a category's
  words. "Two lenders agree to merge" could never enter Business.
- **Impact:** Good sources never reached the pre-spend classifier
  (CAMPAIGN-BUG-129), and stories that merely used a category word filled the
  pool, so paid runs started from weaker candidates.
- **Root cause:** CAMPAIGN-BUG-129 moved the full-text decision to a model, but
  the pool still screened search results with title word matching.
- **Patch:** `SourceCategoryClassifier::screen()` judges a query's fresh
  results by headline and snippet in one batched model call (40 per call,
  cached per candidate and manifest). The pool assigns each candidate the one
  category the model picks and drops those that do not fit the publication.
  Word matching remains only for when the model cannot answer. The refresh
  reports `screened` instead of a fixed `ai_calls: 0`. Repeat stories are
  still judged against the full text.
- **Guard:** `CRITICAL — see BUGLOG.md CAMPAIGN-BUG-147` in
  `CampaignSourcePoolService::screen()` and
  `CampaignSourceClassifierService::screen()`; `CampaignPoolScreeningTest`,
  `SourceScreeningPromptTest`.

---

## CAMPAIGN-BUG-141 — Pool writing rules moved to the article contract

- **Severity:** High
- **Status:** Fixed in 1.4.3, 2026-09-28.
- **Symptom:** `HomepageCategoryPoolDefinition` wrote a long pool instruction
  block into `ai_instructions` that repeated the writer's accuracy rules in
  different words.
- **Root cause:** Each layer carried its own copy of the writing rules.
- **Patch:** The pool no longer writes rules; the application's
  `CampaignArticleContract` owns them once. The pool still blanks the campaign's
  legacy `ai_prompt`, `headline_rules`, `ai_instructions` and
  `operator_instructions`, so an old topic ban (for example "only celebrity
  wealth") never reaches a homepage-pool article (CAMPAIGN-BUG-034).
- **Guard:** `CRITICAL — see BUGLOG.md CAMPAIGN-BUG-141` in
  `HomepageCategoryPoolDefinition::applySettings()`; app tests
  `HomepageCategoryPoolTest` check the rules through the contract.

## CAMPAIGN-BUG-140 — Photo searches for objects were forced to show women

- **Severity:** High
- **Status:** Fixed in 1.4.2, 2026-09-27.
- **Symptom:** On Her Forward article 7982, the inline search "stack of books"
  returned balanced rocks and a woman lying on a bed; "woman holding book"
  returned couples holding hands. Earlier Her Forward photos showed the same
  pattern ("women tequila bottle glass" on 7874).
- **Root cause:** `CampaignMediaAudiencePolicy::qualifySearchTerm()` (from
  CAMPAIGN-BUG-047) prefixed "women" to every photo search whenever the
  headline mentioned women, including object and place scenes.
- **Patch:** only a search that asks for people (founders, workers, speakers,
  an audience and similar) takes the audience word; object and place scenes
  are searched as written. Candidate rejection is unchanged.
- **Guard:** `CRITICAL — see BUGLOG.md CAMPAIGN-BUG-140` in
  `CampaignMediaAudiencePolicy::qualifySearchTerm()`.

---

## CAMPAIGN-BUG-137 — The registry declared repair, but no gate used it

- **Severity:** High
- **Status:** Patched 2026-09-27 04:16:22 EST; released in 1.4.1 with laravel-hexa-app-publish 18.28.0.
- **Symptom:** Paid drafts that failed only an excerpt or image check were
  thrown away and the campaign paid for a new article.
- **Patch:** `complete_excerpt`, `featured_image_relevance` and
  `inline_image_relevance` are `repair` gates, and `repairs()` tells the
  application which failed gates it may fix without AI before redelivering.
- **Guard:** `CampaignPaidDraftResumerTest::test_the_registry_marks_exactly_the_repairable_gates`
  in laravel-hexa-app-publish.

---

## CAMPAIGN-BUG-129 — Word matching decided source category and publication fit

- **Severity:** High
- **Status:** Patched 2026-09-26 22:45 EST; released in 1.3.0 with
  laravel-hexa-app-publish 18.25.0.
- **Impact:** Category and publication-fit decisions were made by matching
  words in titles, snippets and the first 1,600 characters. They blocked good
  drafts after payment (Publication fit was the largest failure class) and let
  bad ones through: a Fashion Institute of Technology speaker-series press
  release was published under Cryptocurrency on blockeditorial.com (article
  7931). Thirty fixes in four days (CAMPAIGN-BUG-105 to 113 and 117 to 120)
  tuned the same vocabulary rules.
- **Root cause:** Titles and word lists cannot tell what a story is about or
  whether it belongs on a publication.
- **Patch:** `SourceCategoryClassifier` (contract), `SourceClassification` and
  `SourceClassificationPrompt`: one structured model decision per source
  returns category, publication fit, subject and reason, validated against the
  manifest's category names. `CampaignSourceRelevancePolicy` uses it for
  `resolveAndFilterHomepageSources()`, `sourceMatchesHomepageCategory()` and
  `allSourcesMatchResolvedIntent()`; the word-matching rules, including the
  CAMPAIGN-BUG-032, 094, 105, 108 and 119 guards, now run only when no
  classification is available. `CampaignGateRegistry` declares every gate's
  stage, cost position (pre/post spend) and action (block, repair, warn).
- **Guard:** `CampaignSourceRelevancePolicy::classifiedHomepageDecision()`.
- **Follow-up (1.4.0, 2026-09-27):** the same classification also sets
  `fits_publication` false for buying guides, product reviews and comparisons,
  "best"/"top" product lists, deals pages and sponsored content, and for a
  story that repeats one of the publication's recent articles (passed as
  `recent_titles`; Publish CAMPAIGN-BUG-124). No extra model call.

## CAMPAIGN-BUG-119 — A homepage group heading became a search term on every lane

- **Severity:** High
- **Status:** Patched 2026-09-26 18:48:00 EST; released in 1.2.7.
- **Impact:** Hexa Cloud (#76) compiled "deep dives & hosting guides" into
  all four lanes. Two of each lane's three or four searches were spent on
  "deep dives & hosting guides news", which returns no category story; on
  2026-09-26 the quic.cloud and Shared Hosting retries found no source.
- **Root cause:** `CampaignDefinitionCompiler::categoryTerms()` passed every
  homepage section heading to `termsForEvidence()`. A heading shared by
  several categories names the group on the homepage, not one category's
  subject. CAMPAIGN-BUG-108 stopped splitting it into words but kept the
  phrase.
- **Patch:** A section heading that appears on more than one category is left
  out of that category's terms. Headings unique to one category still count.
  Existing campaigns keep their compiled terms until their manifest is
  rescanned.
- **Guard:** `CRITICAL — see BUGLOG.md CAMPAIGN-BUG-119` in
  `CampaignDefinitionCompiler::categoryTerms()`.

---

## CAMPAIGN-BUG-109 — A paywall teaser was accepted as a source

- **Severity:** High
- **Status:** Patched 2026-09-25 17:50:00 EST.
- **Impact:** Breaking 9 To 5 article 7840 was sourced on 2026-09-25 from a
  paywalled Law.com page. Only two sentences of the story extracted; the rest
  was the subscription notice and links to other stories, so the slot had to
  be declined.
- **Root cause:** `CampaignSourceContentPolicy` had no check for subscription
  walls, and the extracted word count counted the wall and link list.
- **Patch:** A page showing a subscription-wall phrase is rejected
  (`paywall_teaser_not_article`) when under a third of its 100-word chunks
  mention the headline (0.33 here; full articles with a login prompt measured
  0.64 or more).
- **Guard:** `CRITICAL — see BUGLOG.md CAMPAIGN-BUG-109` in
  `CampaignSourceContentPolicy::inspect()`.

---

## CAMPAIGN-BUG-108 — Category terms split into generic single words matched unrelated stories

- **Severity:** High
- **Status:** Patched 2026-09-25 18:40:00 EST.
- **Impact:** Hexa Cloud (#76) drew a Steamboat benefit concert for its
  Content Delivery Network lane on 2026-09-25 because Snow Bowl was
  "hosting" it; its CDN pool also held game-patch "content" stories. Any
  manifest with an unfamiliar multi-word category could match off-topic news.
- **Root cause:** `HomepageCategorySearchPolicy::termsForEvidence()` split
  every evidence surface into single words. Multi-word names ("content",
  "delivery", "network") and the shared homepage section "Deep Dives &
  Hosting Guides" ("deep", "dives", "hosting", "guides") became match terms.
- **Patch:** Whole phrases are kept. Single words come only from a one-word
  surface or the category description. Existing campaigns keep their compiled
  terms until their manifest is rescanned. (A first version also added a
  3+ word name's initials; "CDN" then matched a Cascadia Daily News letters
  page on 2026-09-25, so initials were removed in 1.2.5.) Homepage chrome
  labels such as "Load More" and "Latest" are skipped (1.2.6): Block Editorial
  (#74) lanes matched an Air Force leadership story through them.
- **Guard:** `CRITICAL — see BUGLOG.md CAMPAIGN-BUG-108` in
  `HomepageCategorySearchPolicy::termsForEvidence()`.

---

## CAMPAIGN-BUG-107 — A video page without article text was accepted as a source

- **Severity:** High
- **Status:** Patched 2026-09-25 17:55:00 EST.
- **Impact:** On 2026-09-25 Her Forward article 7827 was sourced from a Yahoo
  video page. Its extracted 1,077 words were a feed of unrelated headlines
  plus the clip's one-sentence summary, so the slot had to be declined. An
  API-writer run would have paid for a refusal or an unsupported article.
- **Root cause:** `CampaignSourceContentPolicy` rejected video pages only
  when they looked like a clip catalogue (running times). A video page that
  extracts as an unrelated news feed passed.
- **Patch:** A page whose URL path contains `/video/` or `/videos/` is
  rejected (`video_page_without_article_text`) when under a third of its
  100-word chunks mention at least two headline words. Measured on real
  sources: the Yahoo page 0.18; normal articles 0.64–0.80. Short pages and
  generic headlines are not judged.
- **Guard:** `CRITICAL — see BUGLOG.md CAMPAIGN-BUG-107` in
  `CampaignSourceContentPolicy::inspect()`.

---

## CAMPAIGN-BUG-094 — Headline-confirmed manifest sources were rejected as off-category

- **Severity:** High
- **Status:** Patched 2026-09-22 00:02:11 EST in 1.2.1; pending release.
- **Impact:** Rich Reporter operation 6894 extracted a complete 721-word source
  selected for the Lifestyle lane, then rejected it even though `Lifestyle`
  appeared in both the headline and body and no other homepage category
  decisively displaced it. The run spent no AI credits, but it exhausted 164
  seconds on further source checks and published nothing.
- **Root cause:** `HomepageCategorySearchPolicy::matches()` counted body
  occurrences separately from its headline signal. A headline match lowered
  the body threshold from three to two, so one headline match plus one complete-
  body confirmation still failed. The dominant-category resolver preserved the
  selected lane while the strict matcher rejected that same result.
- **Patch:** One complete-body occurrence now confirms an exact headline
  category match. Sources without a headline signal still require three body
  occurrences, and the existing decisive multi-concept reclassification can
  still move a source to a better-supported homepage category.
- **Guard:** A category present in both headline and body must pass its selected
  manifest lane. One body-only incidental mention must still fail, and a
  decisively dominant sibling category must still win before generation.

---

## CAMPAIGN-BUG-091 — Parallel workflow contracts obscured the real campaign lifecycle

- **Severity:** High
- **Status:** Patched 2026-09-21 21:42:52 EST in 1.2.0; pending release.
- **Impact:** The generic package exposed two orchestration shapes for one
  lifecycle, so application code and tests could bind to compatibility ports
  that production did not use. Mutable application settings could also be
  resolved again during a retry instead of preserving the original operation.
- **Root cause:** Historical three-port compatibility types remained beside the
  actual four-stage workflow, and the domain had no versioned immutable run-
  configuration value.
- **Patch:** The package now has one `CampaignWorkflowPort` and one
  `CampaignWorkflowOrchestrator`. The unused three-port adapter, its DTOs and
  its contracts were removed. `CampaignConfigurationSnapshot` canonicalizes,
  fingerprints and verifies application-neutral run input for adapters to
  preserve across retries.
- **Guard:** Keep one production workflow contract. Every retry must consume
  the original verified configuration snapshot; never add a second lifecycle,
  a compatibility execution engine, publication models, site IDs or provider
  clients to this package.

---

## CAMPAIGN-BUG-088 — Generic package embedded publication subject assumptions

- **Severity:** High
- **Status:** Patched 2026-09-21 15:39:52 EST in 1.1.26.
- **Impact:** A new campaign could inherit one of 75 static category vocabularies
  or 12 publication-focus profiles instead of being defined only by its own
  first-party homepage manifest.
- **Root cause:** The reusable search policy supported constructor injection but
  silently loaded publication subject data from package resources when callers
  supplied no configuration.
- **Patch:** The package default now contains only application-neutral structural
  semantics. Category terms compile from each manifest's label, slug,
  description and Elementor section evidence; publication focus defaults to
  none. Applications may still inject reviewed policy data explicitly.
- **Guard:** The generic package must never ship publication names, niche
  profiles, subject synonym tables or campaign-specific search vocabulary.

---

## CAMPAIGN-BUG-070 — Exact word boundary wasted usable near-target drafts

- **Severity:** High
- **Status:** Patched 2026-09-21 01:20:00 EST in 1.1.25.
- **Impact:** A provider could return a complete draft only a few words below
  the 450-word publication target, spend a second request correcting it, and
  still lose the article at the same exact cutoff.
- **Root cause:** One number served as both the generation target and an exact
  acceptance boundary. The provider was also told to produce the shortest
  acceptable draft, leaving no room for cleanup or tokenization variance.
- **Patch:** The generic length policy now separates the publication target,
  a bounded five-percent acceptance tolerance with a 350-word absolute floor,
  and a 50-word generation cushion capped by the configured maximum.
- **Guard:** Adapters must aim providers at the buffered target and evaluate
  final output against the shared accepted minimum; they must not weaken the
  absolute evidence floor or invent site-specific thresholds.

---

## CAMPAIGN-BUG-062 — Numeric equivalence policy omitted qualified and derived values

- **Severity:** High
- **Status:** Superseded 2026-09-21 21:42:52 EST in 1.2.0. The policy had no
  production caller and was removed with the retired claim-by-claim enforcement
  path; this historical entry is retained.
- **Impact:** Application adapters could reject faithful rounded amounts and
  exact differences between two source figures, or implement inconsistent
  publication-specific exceptions.
- **Root cause:** The generic campaign domain had no deterministic numeric
  equivalence contract.
- **Patch:** `CampaignNumericClaimPolicy` accepts explicitly qualified rounding
  within one percent and exact same-scale subtraction only when difference
  language appears beside the claimed value.
- **Guard:** The policy never accepts an unqualified near value, cross-scale
  arithmetic or a number merely because two unrelated source values can produce it.

---

## CAMPAIGN-BUG-061 — Headline vocabulary was conflated with publication fit

- **Severity:** High
- **Status:** Patched 2026-09-21 01:00:56 EST in 1.1.24.
- **Impact:** Manifest-backed articles could be rejected after paid generation
  even when category, source, body and publication-focus evidence all passed.
- **Root cause:** The reusable domain exposed category relevance but no explicit
  decision for when literal headline intent is redundant.
- **Patch:** `CampaignPublicationFitPolicy` makes headline wording independent
  from the four mandatory manifest-backed evidence boundaries.
- **Guard:** Missing source, body, taxonomy or publication-focus evidence still
  requires the normal headline-intent gate and cannot be bypassed.

---

## CAMPAIGN-BUG-060 — Source validation and lane exhaustion lacked generic policies

- **Severity:** High
- **Status:** Patched 2026-09-21 01:00:56 EST in 1.1.24.
- **Impact:** One application-specific regex admitted video catalogues, while a
  temporarily empty selected lane could stop a campaign with fresh candidates
  elsewhere in the same approved manifest.
- **Root cause:** Source-shape validation and lane-rotation decisions lived in
  application flow instead of reusable, input-driven policies.
- **Patch:** `CampaignSourceContentPolicy` rejects repeated media catalogues and
  corrupt token streams, while `CampaignSourceRequirementPolicy` now authorizes
  rotation only from an empty selected lane to stocked manifest-approved lanes.
- **Guard:** These policies contain no site IDs, publication names, database
  models or provider calls; the application remains the I/O adapter.

---

Permanent record of critical and high-severity article campaign bugs that
involve this generic engine. Bug IDs are shared with the Publish app log, so
`CAMPAIGN-BUG-003` means the same incident in both repositories.

## Rules for every contributor and AI agent

1. **Read this file and the
   [laravel-hexa-app-publish BUGLOG](https://github.com/mikeyperes/laravel-hexa-app-publish/blob/main/BUGLOG.md)
   before changing scheduling, pool definitions, manifest mapping, eligibility,
   spend or concurrency policy.**
2. Code marked `CRITICAL — see BUGLOG.md CAMPAIGN-BUG-NNN` is a regression
   guard. Do not remove or "simplify" it. A refactor that moves it must keep
   the behavior and update the entry in the same commit.
3. Log every new critical or high-severity campaign bug here in the same commit
   as its patch, with the bug ID in the commit message.
4. Never delete an entry; mark it Resolved, Superseded or Not a bug.
5. Timestamps are EST (UTC−05:00).

---

## CAMPAIGN-BUG-055 — Press-release lane inherited every publication topic

- **Severity:** High
- **Status:** Patched 2026-09-20 04:02 EST in 1.1.21.
- **Impact:** A normal Bitcoin market article was generated and published in
  the `Press Releases` category because that lane searched the complete
  Cryptocurrency, Blockchain and Podcasts vocabulary instead of release-format
  evidence.
- **Root cause:** `Press Release` and `Press Releases` were classified as
  generic homepage sections. Generic sections intentionally inherit all
  specific homepage subjects, which is correct for cross-topic sections such
  as Features but not for a source format.
- **Patch:** Press-release categories are now specific, application-neutral
  format lanes with release and official-announcement vocabulary. They no
  longer inherit publication-wide topic terms and participate in the existing
  complete-source category reconciliation.
- **Guard:** A homepage with Cryptocurrency, Blockchain and Press Releases must
  compile Press Releases from release-format terms and never include Bitcoin
  or blockchain merely because those are sibling categories.

---

## CAMPAIGN-BUG-058 — Press-release discovery lost publication context

- **Severity:** High
- **Status:** Patched 2026-09-20 04:33:20 EST in 1.1.22.
- **Impact:** The first Press Releases isolation fix correctly stopped the lane
  from treating every publication topic as release-format evidence, but it also
  reduced discovery to generic searches such as `press release news`. A crypto
  publication therefore examined unrelated government, gaming, sports and
  consumer releases before stopping with zero extracted sources.
- **Root cause:** One `terms` collection was serving two different constraints:
  source format and publication subject. Isolating the format removed the
  subject from both queries and full-source validation.
- **Patch:** Source-format lanes now keep `terms` for format evidence and a
  separate `context_terms` set compiled from non-generic, non-format homepage
  categories. Every format query contains both a publication subject and a
  format term. Full-source validation also requires both, while ordinary
  topical news without format evidence can be reclassified to its topical lane.
- **Guard:** A crypto Press Releases lane must accept a crypto press release,
  reject an unrelated sports release, and reclassify ordinary crypto news when
  no press-release evidence exists. Generic sections must never inherit format
  vocabulary as publication subject matter.

---

## CAMPAIGN-BUG-059 — Official announcements lacked literal release labels

- **Severity:** High
- **Status:** Patched 2026-09-20 04:39:44 EST in 1.1.23.
- **Impact:** Contextual Press Releases searches returned current first-party
  announcements, but the format gate rejected them when their title said
  `announces`, `launches` or `unveils` and their page omitted the literal phrase
  `press release`. A valid lane therefore exhausted 106 candidates before AI.
- **Root cause:** Release-format vocabulary modeled document labels but not the
  normal announcement verbs used by first-party release headlines.
- **Patch:** The reusable format vocabulary now recognizes explicit
  announcement verbs while preserving publication subjects in the separate
  `context_terms` requirement. These signals never become publication topics or
  standalone queries.
- **Guard:** A current first-party headline that announces a crypto development
  can satisfy release format, but an unrelated announcement still fails the
  publication-subject requirement and ordinary topical news still fails the
  format requirement.

---

## CAMPAIGN-BUG-054 — Manifest delivery capabilities were discarded

- **Severity:** High
- **Status:** Patched 2026-09-20 03:17 EST in 1.1.20.
- **Impact:** The publication manifest could describe delivery support, but the
  reusable campaign definition retained only taxonomy capabilities. Publish
  therefore had no durable, generic input for deciding whether a site supports
  article audio and attempted TTS on unsupported sites.
- **Root cause:** `PublicationManifestMapper` validated delivery capabilities
  only to establish manifest compatibility and discarded them before compiling
  the immutable campaign definition.
- **Patch:** Current definitions now preserve a normalized
  `delivery_capabilities.article_audio` boolean and expose it through
  `HomepageCategoryPoolDefinition::applySettings()`. Definitions created
  before this field remain fingerprint-compatible and valid until their normal
  manifest refresh adds the capability.
- **Guard:** Application adapters must consume this definition field instead
  of site names, manual campaign flags, plugin probing, or unconditional TTS.

---

## CAMPAIGN-BUG-052 — Generic sections inherited raw ambiguous child labels

- **Severity:** High
- **Status:** Patched 2026-09-20 02:49 EST in 1.1.19.
- **Impact:** The `Plugged In` lane correctly compiled to podcast semantics,
  but the generic `Features` lane still aggregated the pre-context literal
  terms `plugged in` and `plugged`. An unrelated brand could therefore enter
  the generic lane even after the child lane itself was repaired.
- **Root cause:** The first compiler pass built generic-section subjects with
  raw category evidence; contextual child resolution occurred only later.
- **Patch:** The compiler now resolves every specific lane once, caches that
  subject, and builds generic sections only from those resolved semantic terms.
- **Guard:** `Features` inherits podcast terms from a nested `Plugged In` lane
  and never inherits the literal ambiguous phrase.

## CAMPAIGN-BUG-051 — Plain standalone subjects were treated as unsupported labels

- **Severity:** High
- **Status:** Patched 2026-09-20 02:44 EST in 1.1.18.
- **Impact:** After generic sections were repaired, the Smartech Daily rescan
  stopped before AI on the valid `Security` category because it had no parent,
  description, or distinct Elementor heading.
- **Root cause:** The ambiguity gate did not distinguish a self-contained
  subject label from a phrase whose meaning depends on a stop word.
- **Patch:** Unknown labels now compile directly when they contain either one
  standalone content token or at least two content tokens. A phrase such as
  `Plugged In`, whose only content token is paired with a stop word, still
  requires parent or other manifest context.
- **Guard:** `Security` compiles from first-party manifest evidence while the
  uncontextualized `Plugged In` regression remains blocked before AI.

## CAMPAIGN-BUG-050 — Generic homepage sections entered the ambiguity blocker

- **Severity:** High
- **Status:** Patched 2026-09-20 02:39 EST in 1.1.17.
- **Impact:** The first manifest rescan after CAMPAIGN-BUG-048 stopped on a
  normal `Features` lane before AI, preventing an otherwise valid campaign
  definition from being refreshed.
- **Root cause:** Compilation resolved semantic context before branching on a
  known generic section. Generic sections were therefore treated like unknown
  literal labels even though their subject is intentionally inherited from the
  site's specific homepage lanes.
- **Patch:** Generic sections now bypass unknown-label resolution, inherit the
  compiled specific homepage subjects, and store manifest-evidence context.
- **Guard:** A manifest containing `Business` plus `Features` must compile the
  generic lane with business terms and non-empty queries without invoking the
  ambiguity blocker.

## CAMPAIGN-BUG-049 — Source and output length gates contradicted the approved floor

- **Severity:** High
- **Status:** Patched 2026-09-20 02:33 EST in 1.1.16.
- **Impact:** A complete 430-word relevant source was rejected against a
  650-word template floor, while the generated-output gate independently used
  550 words. Discovery then continued to an unrelated source and spent AI
  credits on a draft that could not pass publication fit.
- **Root cause:** The Publish adapter derived source and article floors in two
  separate places instead of using one reusable campaign length policy.
- **Patch:** The generic policy caps the approved article floor at 450 words
  and the single-source evidence floor at 400 words. Lower configured floors
  remain respected down to 350 words.
- **Guard:** Both the output gate and source-extraction boundary must consume
  `CampaignArticleLengthPolicy`; no adapter may recreate independent numeric
  clamps.

## CAMPAIGN-BUG-048 — Ambiguous category labels matched unrelated brands and domains

- **Severity:** High
- **Status:** Patched 2026-09-20 02:25 EST in 1.1.15.
- **Impact:** A homepage lane named `Plugged In` compiled literal `plugged in`
  queries. Discovery rejected one short relevant source, then selected an
  unrelated golf site whose brand/domain contained the same phrase and paid for
  a draft that the publication-fit gate later rejected.
- **Root cause:** Category compilation ignored the trusted parent context in the
  WordPress category URL and treated an otherwise unsupported label as its own
  editorial subject. Old versioned definitions could also fall through the
  legacy compatibility path.
- **Patch:** Unknown child labels now inherit the nearest recognized parent
  category subject from their manifest URL. Literal child names do not become
  query or relevance terms in that case. Unknown labels with no known parent,
  description, or distinct Elementor section fail before AI. Definition schema
  v3 stores the semantic-context source, and every versioned definition must
  validate against the current schema.
- **Guard:** The regression fixture compiles
  `/category/podcasts/plugged-in/` into podcast terms, rejects a Plugged In Golf
  source, rejects an uncontextualized `Plugged In` lane before AI, and rejects
  the old v2 definition as usable.

## CAMPAIGN-BUG-047 — Explicit article audience was dropped from media selection

- **Severity:** High
- **Status:** Generic policy patched 2026-09-19 23:37 EST in 1.1.12; Publish adapter release pending.
- **Impact:** A Grit Daily article explicitly about women entrepreneurs selected
  an inline stock image of a man working alone because its generated search term
  degraded to `small business owner at computer working`.
- **Root cause:** Media search treated each generated phrase independently from
  the article's explicit audience. Fallback queries noticed some audience words,
  but the primary query and candidate acceptance did not preserve them.
- **Patch:** `CampaignMediaAudiencePolicy` qualifies a generic stock query with
  an explicit audience from the article title and rejects descriptive candidate
  metadata that identifies only the conflicting audience. Neutral candidate
  descriptions remain eligible; the policy does not guess from missing metadata.
- **Guard:** An explicit audience must remain in every primary and fallback
  media query. Reject a candidate only on positive conflicting description
  evidence; never infer identity from a URL, article claim or absent metadata.

---

## CAMPAIGN-BUG-046 — Campaign runs lacked durable stage timing and initiator provenance

- **Severity:** High
- **Status:** Patched 2026-09-19 23:34 EST in 1.1.12; Publish adapter release pending.
- **Impact:** A completed campaign operation exposed only coarse operation
  timestamps and inconsistent event durations. It could not prove how long each
  reusable workflow phase took or distinguish a site-native run from Codex,
  Claude, the scheduler, API or direct Artisan execution.
- **Root cause:** Timing was emitted opportunistically by application adapters,
  while the generic lifecycle owned the stage order but did not measure it.
  Initiator identity had no normalized, signed domain record.
- **Patch:** The generic workflow now returns start, finish and duration for the
  complete run and each prepare, discover, generate and deliver phase.
  `CampaignRunProvenance` normalizes the six supported origins, hashes session
  and request identifiers, binds the configuration fingerprint and issues a
  server-verifiable HMAC signature without storing raw session identifiers.
- **Guard:** Every application adapter must persist this generic timing record
  and the signed provenance on its durable run. Never infer Codex or Claude from
  article content, store raw agent session identifiers, or label an
  agent-triggered run as site-native.

**Detailed timing follow-up — 2026-09-20 02:00 EST.** The four lifecycle stages
still hid expensive provider, media and WordPress work inside broad totals.
`CampaignRunTimingReport` now groups application-owned leaf timers into durable
sections, reports the ten slowest tasks, and exposes measured, unmeasured and
overlapping time. Keep application-specific task names in the adapter; the
generic package accepts explicit timing events and contains no Publish or site
logic.

**Delay-attribution follow-up — 2026-09-20 01:54:22 EST.** A 160-second live
run showed that a simple slowest-task list still made an auditor reconstruct
the actual bottlenecks. The generic report now promotes any task or section
that takes at least five seconds or five percent of run time into separate,
ranked `time_intensive_tasks` and `time_intensive_sections`. Each record retains
its run share, remote/local work type, owning boundary, provider, model, target,
attempt, outcome and details. Failed and retried tasks are also separate lists,
so provider retries and failures cannot disappear beneath a successful total.

---

## CAMPAIGN-BUG-043 — Revision redelivery erased saved WordPress tags

- **Severity:** High
- **Status:** Patched 2026-09-19 22:25 EST in 1.1.11.
- **Impact:** Transit Tomorrow article 7622 retained three saved Publish tags,
  but its accepted refinement redelivery updated WordPress post 462596 with an
  empty tag-ID list. The public post lost every tag even though its category,
  author, media and saved article record remained correct.
- **Root cause:** Verified taxonomy recovery stopped after the newest same-post
  attestation supplied any valid category. It did not continue to older
  verified evidence when a taxonomy family still expected by the caller, such
  as `tag_ids`, was absent from that newer attestation.
- **Patch:** The generic recovery policy now accepts the taxonomy families the
  caller still expects and walks newest-to-oldest same-output attestations until
  all of those families are recovered. It still stops after the newest evidence
  satisfies the caller, so an intentionally removed taxonomy is not revived.
- **Guard:** A newer verified category-only attestation followed by an older
  category-and-tag attestation must recover tags only when the caller still
  requires tags. Never treat one recovered taxonomy family as proof that every
  expected family is present.

---

## CAMPAIGN-BUG-003 — Manifest-only pool validation invalidated live campaigns

- **Severity:** Critical (caused the 41-hour scheduler outage logged as
  CAMPAIGN-BUG-001 in laravel-hexa-app-publish)
- **Status:** Open — plugin rollout to affected sites in progress
- **Code here:** `src/Discovery/HomepageCategoryPoolDefinition.php`
  `isUsableManifestDefinition()`; `src/Discovery/PublicationManifestMapper.php`
  `MANIFEST_PATH` (`/wp-json/smpi/v1/publication-manifest`)

**What happened.** A homepage category pool is only usable when it was built
from the `smp-publication-integration` WordPress plugin manifest: it needs
`retrieval_method = smp_publication_manifest`, `manifest_api_version = 1`,
`manifest_plugin_version` 2.0.5 or later, and SHA-256 `manifest_fingerprint`
and `fingerprint`. Publish commit `d1629cb5` (2026-09-14 17:13:57 EST) enforced
this while 12 active campaigns still held pools scanned the old way earlier
that day. Their sites run plugin 1.0.22–2.0.4 or no plugin, and plugin 2.0.5
had not been released, so those pools could not be rebuilt.

**Guard.** A change that tightens `isUsableManifestDefinition()` or the manifest
contract must ship with a rescan or migration of every live campaign it
affects, and the plugin version it depends on must be released first.

---

## CAMPAIGN-BUG-006 — Manifest pools ran with no publication focus

- **Severity:** High
- **Status:** Superseded 2026-09-19 by CAMPAIGN-BUG-034
- **Code here:** `PublicationManifestMapper::map()` campaign-editorial focus
  fallback; `HomepageCategorySearchPolicy::publicationFocus()` celebrity-wealth
  profile with `surface = headline`, plus wider medical and transport triggers;
  `matchesPublicationFocus()` headline-only surface.

**Guard — do not remove.** Code marked `CRITICAL — see laravel-hexa-app-publish
BUGLOG.md CAMPAIGN-BUG-006`. An empty focus silently disables the focus gate.

**Superseding correction.** The campaign-editorial fallback fixed a missing
manifest input by importing mutable legacy campaign state. Version 2 definitions
instead compile only the richer first-party manifest identity, categories,
descriptions and Elementor section evidence. Explicit specialist identity still
creates a focus; broad publications correctly have no mandatory niche focus.

**2026-09-17 addition (1.0.9).** An entrepreneurship profile (`surface = headline`)
for identities such as "Your Entrepreneurial Journey Starts Here" (breaking9to5.com,
campaign 39). Without it the campaign published "Economic Collapse Pushes Afghan
Migrants Out of Iran…" (article 7478) and earlier Indian political and
enforcement stories. Against its last 25 headlines the profile blocks those and
passes founder, small-business and company stories.

---

## CAMPAIGN-BUG-009 — Generic-only homepages failed the scan

- **Severity:** High
- **Status:** Patched 2026-09-16 — full entry in the laravel-hexa-app-publish BUGLOG
- **Code here:** `PublicationManifestMapper::buildSearchCategories()` falls back
  to focus terms when no section has a specific subject. A campaign-topic phrase
  fallback was removed in 1.0.7 after it produced lanes that never passed
  relevance (campaign 63).

---

## CAMPAIGN-BUG-011 — Sentence-style discovery query returned nothing

- **Severity:** High
- **Status:** Patched 2026-09-17 in 1.0.7 — full entry in the laravel-hexa-app-publish BUGLOG
- **Code here:** `CampaignSourceRelevancePolicy::alignDiscoveryQueryWithResolvedIntent()`
  now builds a compact OR-group query without instruction prose.

**Guard — do not remove.** Code marked `CRITICAL — see laravel-hexa-app-publish
BUGLOG.md CAMPAIGN-BUG-011`.

---

## CAMPAIGN-BUG-014 — Business headlines about rates or inflation failed the lane check

- **Severity:** Medium (paid draft rejected; campaign 39 published nothing)
- **Status:** Patched 2026-09-17 in 1.0.8
- **Impact:** Operation #6636 (campaign 39, Breaking 9 To 5) found a Fox Business
  Federal Reserve rate-hike story through "business news", generated "Fed Lifts
  Interest Rates as Stubborn Inflation Persists", then failed Publication fit:
  the headline contained none of the Business lane terms (business, companies,
  economy, earnings, acquisition).

**Patch.** `HomepageCategorySearchPolicy::VOCABULARY['business']` adds interest
rates, inflation, federal reserve, markets, revenue and profit after the first
five query terms, so queries are unchanged. The Fed headline now passes; the
off-topic Rich Reporter headlines from CAMPAIGN-BUG-006 still fail. Pools store
terms at scan time, so campaigns 39 and 52 were rescanned.

---

## CAMPAIGN-BUG-020 — Law publication accepted a general economy article

- **Severity:** High (off-topic article published on Law News Day)
- **Status:** Patched 2026-09-17 in 1.1.2; affected campaign pool requires rebuild
- **Impact:** Campaign 68 article 7517 published a Russia wartime-economy story
  under `Features`, even though the story had no legal subject. The automated
  publication-fit check passed on `economy`, `interest rates`, `inflation` and
  other general business terms.

**Root cause.** `Business Law` had no exact category vocabulary, so compound
label expansion matched `business` and supplied general economy terms. The
publication-focus resolver also had no legal-news identity, so `Law News Day`
did not require law, courts, regulation, litigation or legal practice to be the
story's subject. The generic `Features` lane inherited the same business-only
terms.

**Patch.** Add exact `Business Law` and `Law` vocabularies and a headline-only
legal-news publication focus. General economy stories no longer pass merely on
business language, while court, regulation, litigation, compliance and legal-
practice stories remain eligible. Rebuilding a manifest pool applies the new
terms and focus to every relevant category without site-specific configuration.

**Guard — do not remove.** Keep legal-publication focus headline-bound and keep
`Business Law` distinct from the broad `business` vocabulary. Regression tests
must include the rejected Law News Day economy headline and an accepted court
or regulation headline.

---

## CAMPAIGN-BUG-023 — Paid refinement dropped reviewed inline images

- **Severity:** High (paid refinement could never be accepted)
- **Status:** Patched 2026-09-18 20:03:02 EST in 1.1.3
- **Owner:** also logged in laravel-hexa-app-publish

**Impact.** Law News Day article 7559 used one paid Haiku refinement pass to
address semantic and metadata findings. The model returned revised prose but
omitted both reviewed inline image figures. The publication audit correctly
raised `inline_image_relevance`, rejected the candidate and preserved the live
article, but the paid pass was consumed without a usable revision.

**Root cause.** The revision prompt asked the model to preserve inline images,
but the reusable flow treated that request as the only preservation mechanism.
Model output therefore controlled media that had already been selected,
reviewed and published.

**Patch.** `Refinement/ArticleRevisionMediaPreserver` removes model-returned
images and deterministically restores the exact reviewed figures, standalone
images and photo placeholders at their approximate original body positions.
The Publish adapter invokes it before sanitizing and auditing a candidate.

**Guard — do not remove.** Existing reviewed media must stay outside the paid
generative boundary. A revision may change prose and metadata, but it may
neither omit nor invent inline media. Unit coverage includes omitted,
substituted and newly invented images.

---

## CAMPAIGN-BUG-030 — Oversized complete source reached the writing boundary

- **Severity:** High (a reserved campaign slot failed before generation)
- **Status:** Patched 2026-09-19 12:14 EST in 1.1.4
- **Owner:** also logged in laravel-hexa-app-publish

**Impact.** Rich Reporter operation 6777 selected one 57,061-character annual
celebrity-obituary roundup. Extraction accepted it, but the writer correctly
refused the packet at its 50,000-character limit. No AI generation ran and the
slot produced no article.

**Root cause.** The complete-source safety limit existed only at the final
prompt boundary. Discovery and replacement selection had no reusable packet
budget policy, so they could declare an impossible source set ready.

**Patch.** `CampaignSourcePacketBudgetPolicy` keeps complete primary sources in
priority order up to the shared 50,000-character limit and reports every
rejection. The Publish adapter applies it before generation and continues its
existing bounded replacement discovery whenever too few sources remain.

**Guard — do not remove.** Never clip a factual source to make it fit. Reject
the complete source before paid generation, preserve the exact budget in this
generic policy, and let the campaign's bounded replacement route find another
publication-ready source.

---

## CAMPAIGN-BUG-031 — Incidental phrase locked the wrong homepage category

- **Severity:** High (wrong category and off-topic media reached a live post)
- **Status:** Patched 2026-09-19 12:36 EST in 1.1.5
- **Owner:** also logged in laravel-hexa-app-publish

**Impact.** Rich Reporter article 7605 was locked to `Travel` because its
source headline ended with “luxury travel,” although the complete article was
about California school funding, the governor, the Legislature and the state
budget. The generated post inherited Travel and selected an airplane image.

**Root cause.** Category rotation locked the discovery lane before extraction.
The complete-source relevance check only counted selected-lane mentions and
never compared the extracted article with the publication's other specific
manifest categories. Repeated incidental wording could therefore preserve the
wrong lane even when another category clearly dominated the complete source.

**Patch.** `HomepageCategorySearchPolicy` now scores complete extracted source
text across every specific manifest category. Reclassification requires at
least three distinct concepts and a decisive lead, while generic sections such
as Trending remain stable. Politics keeps its original five query terms and
adds full-source public-budget signals after them. `CampaignSourceRelevancePolicy`
exposes the deterministic result to the Publish adapter before generation.

**Guard — do not remove.** Compare complete source text before AI generation,
require decisive multi-concept evidence, preserve generic selected sections,
and never use one incidental phrase as proof that a category dominates.

---

## CAMPAIGN-BUG-032 — Saved-article audit rejected the reconciled homepage category

- **Severity:** High (the supported no-AI correction route could not repair the live post)
- **Status:** Patched 2026-09-19 12:51 EST in 1.1.6
- **Owner:** also logged in laravel-hexa-app-publish

**Impact.** Rich Reporter article 7605 was correctly reclassified from its
incidental discovery lane to the dominant complete-source category before the
correction was retried. The saved-article publication audit nevertheless used
the older literal lane-term matcher and rejected that same category, leaving
the wrong live taxonomy and image in place.

**Root cause.** The complete-source resolver returned only whether a different
category decisively displaced the selected one. A recovery audit no longer has
the discarded pre-extraction category, so it could not prove that its stored
specific category was already the strongly supported winner.

**Patch.** `HomepageCategorySearchPolicy::resolveDominantCategory()` now also
reports `selected_category_supported` when the selected specific category is
the highest-scoring lane across all eligible categories with the same minimum
score and distinct-concept evidence required by reclassification. The shared
source policy combines current generic vocabulary with saved manifest terms so
every attached source is evaluated independently with the same category
meaning. Generic sections remain unsupported by this signal and keep their
separate lane policy.

**Guard — do not remove.** Generation and saved-article recovery must consume
the same complete-source category evidence. Compare all eligible categories,
preserve per-source relevance, do not duplicate thresholds in an adapter, treat
a generic section as a dominant subject, or accept a stored specific category
that is not the supported winner.

---

## CAMPAIGN-BUG-034 — Legacy campaign text contaminated manifest definitions

- **Severity:** High (new publications could require recurring custom repair)
- **Status:** Patched in source 2026-09-19 13:38:27 EST; pending coordinated release and migration

**Impact.** When a homepage manifest did not match a hardcoded profile, its
campaign name/topic could become a mandatory publication focus. Vocabulary and
focus branches also lived in the classifier, so an unfamiliar category could
require a PHP change before setup worked.

**Root cause.** The saved campaign row was treated as discovery input, and
declarative language data was mixed with policy algorithms.

**Patch.** `CampaignDefinition` schema 2 and `CampaignDefinitionCompiler`
compile one fingerprinted policy input from the validated manifest only.
Category vocabulary and first-party identity profiles are package resources;
unknown categories derive bounded terms from their manifest label, description,
slug and Elementor section evidence. App binding metadata is excluded from the
semantic fingerprint. Partial collection fails before generation. Version 1
definitions remain readable until coordinated migration, while malformed
version 2 definitions cannot fall back to legacy validation.

**Guard — do not remove.** New setup/activation/refresh must require a current
definition. Never use campaign names, topics, site IDs or saved prompt text to
compile manifest policy. Migrate live version 1 pools before enforcing version
2 at runtime.

---

## CAMPAIGN-BUG-035 — Companion source prevented correct lane reconciliation

- **Severity:** High (correct primary source could be rejected before generation)
- **Status:** Patched in source 2026-09-19 13:38:27 EST; pending coordinated release

**Impact.** A complete primary source could clearly belong to another homepage
category, but an unrelated companion source reinforced the stale discovery lane
enough to block reclassification.

**Root cause.** Aggregate scoring ran before the priority-ordered primary source
was resolved, and the early selected-lane gate did not share the final article
classifier's full-whitelist semantics.

**Patch.** `resolveAndFilterHomepageSources()` resolves the complete primary
source across every fixed manifest category before lane rejection, returns the
resolved category ID, then checks each companion independently against that same
lane and focus. Current definitions use this path in the generic prefilter;
legacy definitions retain their prior behavior until migration.

**Guard — do not remove.** Preserve source priority, compare the full whitelist
before selected-lane rejection, keep fixed manifest IDs, and reject every
unrelated companion independently before any paid generation.

---

## CAMPAIGN-BUG-036 — Structured manifest warnings were rejected as malformed

- **Severity:** High (valid SMP manifests could not reach actionable partial-scan reporting)
- **Status:** Patched and released in 1.1.8 on 2026-09-19; pending coordinated deployment

**Impact.** Rich Reporter compiled, but Her Forward, Block Editorial,
Breaking 9 To 5 and Americas Gone Viral previews stopped with `manifest
collection warnings are malformed` instead of reporting the actual incomplete
Elementor query evidence. No paid generation ran.

**Root cause.** The mapper accepted collection warnings only as strings. SMP
Publication Integration 2.0.9 has always emitted machine-readable objects with
`code`, `message`, widget/template provenance and structured `context`.

**Patch.** The mapper now validates the producer's exact warning-object shape,
bounds and sanitizes code/message/provenance/context, and includes up to three
safe structured summaries in the partial-collection exception. Malformed
objects still fail closed, and every genuine `collection_status=partial`
manifest still stops before definition compilation or paid work.

**Guard — do not remove.** Keep warning parsing aligned with the plugin's
machine-readable schema. Never cast warning arrays to strings, discard their
diagnostic code/context, or allow a partial collection to become runnable.

---

## CAMPAIGN-BUG-037 — Zero-category native widget invalidated a complete manifest

- **Severity:** High (generic campaign setup was blocked for a valid publication)
- **Status:** Released in 1.1.9 on 2026-09-19; pending live runtime activation
- **Code here:** `PublicationManifestMapper::queryWidgetEvidence()`

**Impact.** Block Editorial's complete SMP 2.0.11 manifest could not compile a
campaign definition. Its homepage exposed all seven eligible categories with
matched query-widget sources, but one additional Press Releases widget returned
six posts with no public WordPress category terms. The scan stopped before any
AI call with `an Elementor query widget is incomplete or incompatible`.

**Root cause.** SMP deliberately records a successfully resolved native query
even when its result contributes zero category terms. The mapper incorrectly
required every individual query widget to contain a category instead of treating
that record as zero evidence and validating the category union across all widgets.

**Patch.** An empty `categories` array is accepted as zero evidence only when
the widget records a warning-free, successfully resolved native Elementor Pro
or JetEngine query with bounded result counts. It adds no IDs or sources. The
existing nonempty homepage catalog, exact catalog-to-widget union, and per-
category source checks still require complete evidence for every declared
homepage category.

**Guard — do not remove.** A zero-category widget never supplies campaign
evidence. Reject legacy or unresolved empty widgets, unrecognized providers,
warnings and invalid result bounds. Do not weaken partial-collection rejection,
accept a missing or non-array `categories` field, or bypass the exact category-
union and source-matching checks.

---

## CAMPAIGN-BUG-038 — Mapper rejected the released 50-result manifest contract

- **Severity:** High (generic campaign setup was blocked after a valid complete manifest)
- **Status:** Patched in 1.1.10 on 2026-09-19; focused regression passed and live campaign 78 retry is pending
- **Code here:** `PublicationManifestMapper::isResolvedZeroCategoryWidget()`

**Impact.** SEO My Company's SMP 2.0.15 manifest proved its 24-item homepage
directory query complete with a 50-result bound and no warnings, but the generic
mapper still allowed only the former 25-result ceiling. The same contract also
did not recognize SMP's safely resolved `jet_engine_query_builder` provider.
Setup stopped before any AI call.

**Root cause.** The producer's bounded native-query contract evolved without the
consumer's allow-list and maximum being advanced in the same release sequence.

**Patch.** Accept result limits through 50 and add the exact
`jet_engine_query_builder` provider. Preserve every existing warning-free,
resolved, integer-bound, category-union, and per-category source requirement.
The focused fixture covers both a 24-of-50 Elementor result and a warning-free
Query Builder zero-category result, while retaining unresolved-provider
rejection. The focused PHPUnit run passed with 1 test and 3 assertions.

**Guard — do not remove.** Keep this consumer contract synchronized with SMP's
released bounded providers. Never accept arbitrary provider names, limits over
50, warnings, unresolved queries, malformed counts, or zero-category records as
positive category evidence.
