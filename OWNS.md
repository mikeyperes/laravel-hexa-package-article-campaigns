# What this package owns

The reusable rules of an article campaign: what a campaign covers, which
stories it accepts and picks, how a correction is cleaned up, and when a run
may start. It holds no table, screen, provider client or WordPress call; the
application supplies those.

- `final class CandidatePoolStateMachine`: the states a candidate story moves through.
- `final class HomepageCategoryQueryPlanner`: which searches a campaign runs, in order.
- `final readonly class CoverageFocus`: a reviewed editorial beat layered on a campaign.

## How to call it

- Call `hexa_package_article_campaigns\Discovery\HomepageCategoryQueryPlanner`: the ordered searches of a campaign.
- Call `hexa_package_article_campaigns\Discovery\HomepageCategorySearchPolicy`: the word rules of a section.
- Call `hexa_package_article_campaigns\Discovery\CandidateRanking`: how old a story may be and which one comes first.
- Call `hexa_package_article_campaigns\Discovery\CandidateSelection`: which stories go together in one article.
- Call `hexa_package_article_campaigns\Policies\CampaignSourceContentPolicy`: whether a read page can be the source of an article, and why not.
- Call `hexa_package_article_campaigns\Policies\CandidateRejectionPolicy`: why a candidate story may not be used in a section.
- Call `hexa_package_article_campaigns\Policies\CampaignEventDuplicatePolicy`: whether two headlines tell the same event.
- Call `hexa_package_article_campaigns\State\CandidatePoolStateMachine`: the next state of a candidate story.
- Call `hexa_package_article_campaigns\Refinement\CorrectionNormalizer`: the article fields a sent correction changes, or why it is refused.
- Call `hexa_package_article_campaigns\Refinement\CorrectionDeliveryPolicy`: whether a corrected article may go out, how, and what stops it.
