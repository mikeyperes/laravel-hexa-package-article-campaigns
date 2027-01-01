# laravel-hexa-package-article-campaigns

Holds the rules of an article campaign: what a campaign covers, which stories it accepts and picks, when it may run, what a finished article must pass and how a correction is cleaned up. It has no table, page, route, command or setting, and it calls no news service, AI service or website. The application supplies all of that.

## Identity

- Kind: Laravel package
- Package slug: `article-campaigns`
- Composer name: `hexawebsystems/laravel-hexa-package-article-campaigns`
- PHP namespace: `hexa_package_article_campaigns`
- Version: `1.16.2`
- Installed on: Publish

## Required packages and tools

All four are declared in `composer.json`.

- PHP `^8.2`: the language.
- `illuminate/support` `^11.0|^12.0`: collections, text helpers and the service provider.
- `illuminate/validation` `^11.0|^12.0`: the error raised for a refused correction.
- `nesbot/carbon` `^3.0`: dates and times.

## Features

**What a campaign covers**

- **Campaign definition.** `PublicationManifestMapper::map()` checks a publication's own manifest, already read by the application, and turns it into a `CampaignDefinition`: the publication, its homepage sections with their category IDs, their search subjects and an optional focus. The current definition is version 3 and carries a fingerprint; a changed or older numbered definition is refused. Main files: `src/Discovery/PublicationManifestMapper.php` and `src/Data/CampaignDefinition.php`.
- **Definition check.** `HomepageCategoryPoolDefinition::isCurrentManifestDefinition()` accepts only the current version and is the one for setup, activation and refresh. `isUsableManifestDefinition()` also accepts saved definitions from before versions were numbered.
- **Coverage focus.** `CoverageFocus` adds a reviewed subject to a campaign: what it covers, which sections receive it, which publishers are searched first and how old a story may be. Main file: `src/Data/CoverageFocus.php`.

**Finding and choosing stories**

- **Search plan.** `HomepageCategoryQueryPlanner::plan()` gives the searches of a campaign in order, taking the sections in turn. `HomepageCategorySearchPolicy` holds the words that belong to a section. Main files in `src/Discovery/`.
- **Story checklist.** `StoryChecklist` is the one list of 23 numbered rules a story must pass. Rules 1 to 10 are for code to check and 11 to 23 for the AI judge. `SourceClassificationPrompt` writes the judge's request and reads its answer; anything outside the publication's own sections is ignored. When every section is only a format, such as Features, the campaign focus may supply the subject, and the story must match a subject in it. Main files in `src/Classification/`.
- **Word checks.** `CandidateRejectionPolicy` says why a story may not be used in a section, `CampaignSourceContentPolicy` why a page cannot be a source, `CampaignSourceRelevancePolicy` which section a set of sources belongs to, `CampaignNegativeTopicMatcher` which excluded topic it matches, and `CampaignEventDuplicatePolicy` and `SourceIdentityPolicy` whether it is a repeat.
- **Picking.** `CandidateRanking` sets the oldest age and the order of stories: 14 days unless the coverage focus says otherwise, and no limit for sections whose stories do not age. `CandidateSelection` puts together the stories of one article: the first fixes the section and the event, and every later one must tell the same event.

**Running a campaign**

- **Order of a run.** `CampaignWorkflowOrchestrator::run()` runs four steps, prepare, discover, generate and deliver, stops at the first failure and returns the time each took. Main file: `src/Orchestration/CampaignWorkflowOrchestrator.php`.
- **States.** `CampaignRunStateMachine` and `CandidatePoolStateMachine` refuse a change of state that is not allowed.
- **Schedule.** `CampaignSchedulePolicy` works out the next run, the retry after a failure or an outage and a campaign's current time window.
- **Limits.** `CampaignSearchSpendPolicy` says whether a paid search may still be made. Its defaults per article are 1 call for the same search, 3 paid calls, 8 web searches and $0.35, with $1.00 per campaign and $3.00 in all over 24 hours. `CampaignConcurrencyPolicy` defaults to 4 runs at once and 2 per publication. The application counts the use and enforces the answer.
- **Delivery mode.** `CampaignModeResolver` turns `auto-publish`, `pending-review` and `draft-wordpress` into the WordPress status. An unknown value counts as `auto-publish`.
- **Gates.** `CampaignGateRegistry` is the declared list of checks before and after paid writing, and whether a failure blocks the article, repairs it or only warns.

**The article**

- **Length and sources.** `CampaignArticleLengthPolicy` sets the word limits, never below 350, and `CampaignSourcePacketBudgetPolicy` keeps whole sources within 50,000 characters.
- **Categories, tags and photos.** `CampaignTaxonomyPolicy` limits them to what the publication has, and `CampaignMediaAudiencePolicy` keeps a photo search on the people the article names.
- **Corrections.** `CorrectionNormalizer` turns a sent correction into the exact fields to save, or refuses it with the reason. `CorrectionDeliveryPolicy` says whether the corrected article may go out, how, and which findings stop it. `ArticleRevisionMediaPreserver` puts reviewed photos back into a rewritten text. Main files in `src/Refinement/`.
- **Records of a run.** `CampaignConfigurationSnapshot` fixes the settings a run started with, `CampaignRunProvenance` signs and checks where a run came from, and `CampaignRunTimingReport` sums up its times.

## How it is used

Other code calls the classes; `OWNS.md` lists them. The package has no pages, routes or commands. An application starts a run by implementing `CampaignWorkflowPort` and passing it to `CampaignWorkflowOrchestrator::run()`.

## Extension points

- `Contracts\CampaignWorkflowPort`: the application's work for the four steps of a run.
- `Contracts\SourceCategoryClassifier`: the application's AI judge. When it returns `null`, the word rules decide.
- `Contracts\CorrectionTarget`: the saved article a correction is for.
- `CampaignGateRegistry` takes the application's own action per gate; an unknown action is ignored.
- `HomepageCategorySearchPolicy` takes the application's own section words and focus profiles in place of `resources/category-semantics.php`.
- `CampaignEligibilityPolicy` takes the article types and delivery modes the application allows.

## What it calls

Nothing outside the libraries above.

## Code layout

- `src/Contracts/`: what the application supplies.
- `src/Data/`: the fixed values passed between the parts.
- `src/Discovery/`: campaign definitions, searches, ranking and picking.
- `src/Classification/`: the story checklist and the AI judge's request.
- `src/Policies/`: the rules, one per class.
- `src/Refinement/`: corrections.
- `src/Orchestration/`, `src/State/`, `src/Scheduling/` and `src/Gates/`: runs, states, times and checks.
- `src/Telemetry/`: where a run came from and how long it took.
- `src/Providers/`: the service provider, which registers nothing.
- `resources/category-semantics.php`: the section names that are not a subject.
- `tests/`: the tests.
- `AGENTS.md`: the rules for changing this code.
- `BUGLOG.md`: the bug log. Its entries are named `CAMPAIGN-BUG-<number>`, and comments in the code point to them.

## Tests

Covered: campaign definitions, search words, the judge's request, ranking, picking and refusing stories, page text, article length, source size, delivery modes, photo audience, corrections, the timing of a run, run records and delivery term recovery. The schedule, the spending limits and the gates have no test here.

Run from the application root: `php scripts/test-packages.php --package=laravel-hexa-package-article-campaigns`
