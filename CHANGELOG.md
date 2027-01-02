# Changelog

## 1.17.0 - 2027-01-01
- Added from the Publish application: `CampaignSeoFocusKeywordResolver`, `SourceAccessDiagnosis` and `AutoWritingPace`, unchanged, so any application with campaigns can use them.

## 1.16.3 - 2027-01-01
- Changed: Rule 20 (Not a repeat) lets a follow-up on a running story pass when its text reports a new fact, such as a ruling, result, new figure, decision or arrest.

## 1.16.2 - 2027-01-01
- Fixed: Searches that ask for press releases run after every other search of a campaign (CAMPAIGN-BUG-261 in the Publish application's bug log). The story rules refuse reprinted releases, so 9 of 340 such stories were accepted in 30 days while real topics waited.

## 1.16.1 - 2027-01-01
- Changed: A source story needs 250 words, down from 400 (`CampaignArticleLengthPolicy::minimumSourceWords`). In 30 days 1,477 stories were refused as too short and 845 of them held 200 to 399 words. The article's own length rules are unchanged.

## 1.16.0 - 2026-12-26
- Added: The package owns whether a corrected article may go out, how, and which findings stop it (`CorrectionDeliveryPolicy`), moved unchanged from the Publish application with its incident guards (CAMPAIGN-BUG-154, 199, 200, 216).

## 1.15.0 - 2026-12-26
- Added: The package owns what a sent article correction changes, or why it is refused (`CorrectionNormalizer`), moved unchanged from the Publish application with its incident guards (CAMPAIGN-BUG-027, 029, 033, 121, 213, 215). The application describes the saved article through the `CorrectionTarget` contract.

## 1.14.0 - 2026-12-26
- Added: The package owns which stories go together in one article (`CandidateSelection`), moved unchanged from the Publish application.

## 1.13.0 - 2026-12-26
- Added: The source content policy also owns where the article text ends, its word count and why a read page cannot be a source, moved unchanged from the Publish application.

## 1.12.0 - 2026-12-26
- Added: The package owns why a candidate story may not be used in a section (`CandidateRejectionPolicy`), moved unchanged from the Publish application with its incident guards (CAMPAIGN-BUG-153, 158, 159).

## 1.11.0 - 2026-12-26
- Added: The package owns how old a candidate story may be and which candidate a campaign looks at first (`CandidateRanking`), moved unchanged from the Publish application.

## 1.10.3 - 2026-12-26
- Fixed: Corrected a test written before saved campaign topics became a source scope (cb5e641, CAMPAIGN-BUG-177).

## 1.10.2 - 2026-11-28
- Changed: Application-owned regression references are described without tying shared source to an application package name.

## 1.10.1 - 2026-11-01
- Fixed: Campaigns whose categories are only formats are screened by their explicit editorial scope in both source screening paths. All other checklist rules are unchanged (CAMPAIGN-BUG-247).

Earlier release history is available in Git.
