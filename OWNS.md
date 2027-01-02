# What this package owns

The reusable rules of an article campaign: what a campaign covers, which
stories it accepts and picks, how a correction is cleaned up, and when a run
may start. It holds no table, screen, provider client or WordPress call; the
application supplies those.

- `final class CandidatePoolStateMachine`: the states a candidate story moves through.
- `final class HomepageCategoryQueryPlanner`: which searches a campaign runs, in order.
- `final readonly class CoverageFocus`: a reviewed editorial beat layered on a campaign.

## How to call it

- Call `hexa_package_article_campaigns\Discovery\PublicationManifestMapper`: a campaign definition from a publication's manifest.
- Call `hexa_package_article_campaigns\Discovery\HomepageCategoryPoolDefinition`: whether a saved definition may still be used.
- Call `hexa_package_article_campaigns\Discovery\HomepageCategoryQueryPlanner`: the ordered searches of a campaign.
- Call `hexa_package_article_campaigns\Discovery\HomepageCategorySearchPolicy`: the word rules of a section.
- Call `hexa_package_article_campaigns\Discovery\CandidateRanking`: how old a story may be and which one comes first.
- Call `hexa_package_article_campaigns\Discovery\CandidateSelection`: which stories go together in one article.
- Call `hexa_package_article_campaigns\Classification\StoryChecklist`: the 23 rules a story must pass, with their names.
- Call `hexa_package_article_campaigns\Classification\SourceClassificationPrompt`: the AI judge's request, and its checked answer.
- Call `hexa_package_article_campaigns\Policies\CampaignSourceContentPolicy`: whether a read page can be the source of an article, and why not.
- Call `hexa_package_article_campaigns\Policies\CampaignSourceRelevancePolicy`: which section a set of sources belongs to, and which sources do not fit.
- Call `hexa_package_article_campaigns\Policies\CandidateRejectionPolicy`: why a candidate story may not be used in a section.
- Call `hexa_package_article_campaigns\Policies\CampaignEventDuplicatePolicy`: whether two headlines tell the same event.
- Call `hexa_package_article_campaigns\Policies\SourceIdentityPolicy`: whether a source or title was used before.
- Call `hexa_package_article_campaigns\Policies\CampaignSearchSpendPolicy`: whether a paid search may still be made.
- Call `hexa_package_article_campaigns\Policies\CampaignModeResolver`: the WordPress status of a campaign's delivery mode.
- Call `hexa_package_article_campaigns\Policies\CampaignArticleLengthPolicy`: how many words an article and its sources need.
- Call `hexa_package_article_campaigns\Policies\CampaignTaxonomyPolicy`: the categories and tags an article may have.
- Call `hexa_package_article_campaigns\Gates\CampaignGateRegistry`: the checks of an article and what a failure does.
- Call `hexa_package_article_campaigns\Policies\CampaignSeoFocusKeywordResolver`: the search phrase of an article, taken from its own title and opening.
- Call `hexa_package_article_campaigns\Policies\SourceAccessDiagnosis`: why an outlet's page could not be read, in plain words.
- Call `hexa_package_article_campaigns\Scheduling\AutoWritingPace`: whether the next automatic article may start.
- Call `hexa_package_article_campaigns\Scheduling\CampaignSchedulePolicy`: when a campaign runs next.
- Call `hexa_package_article_campaigns\Orchestration\CampaignWorkflowOrchestrator`: the four steps of a run, through `Contracts\CampaignWorkflowPort`.
- Call `hexa_package_article_campaigns\State\CandidatePoolStateMachine`: the next state of a candidate story.
- Call `hexa_package_article_campaigns\Refinement\CorrectionNormalizer`: the article fields a sent correction changes, or why it is refused.
- Call `hexa_package_article_campaigns\Refinement\CorrectionDeliveryPolicy`: whether a corrected article may go out, how, and what stops it.
- Call `hexa_package_article_campaigns\Refinement\ArticleRevisionMediaPreserver`: a rewritten text with its reviewed photos put back.
