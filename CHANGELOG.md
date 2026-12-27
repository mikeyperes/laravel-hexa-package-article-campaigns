# Changelog

## 1.14.0 (2026-12-26 EST)

- Own which stories go together in one article (CandidateSelection), moved unchanged from the Publish application.

## 1.13.0 (2026-12-26 EST)

- The source content policy also owns where the article text ends, its word count and why a read page cannot be a source, moved unchanged from the Publish application.

## 1.12.0 (2026-12-26 EST)

- Own why a candidate story may not be used in a section (CandidateRejectionPolicy), moved unchanged from the Publish application with its incident guards (CAMPAIGN-BUG-153, 158, 159).

## 1.11.0 (2026-12-26 EST)

- Own how old a candidate story may be and which candidate a campaign looks at first (CandidateRanking), moved unchanged from the Publish application.

## 1.10.3 (2026-12-26 EST)

- Correct a test written before saved campaign topics became a source scope (cb5e641, CAMPAIGN-BUG-177).

## 1.10.2 (2026-11-28 EST)

- Describe application-owned regression references without tying shared source to an application package name.

## 1.10.1 (2026-11-01 23:15:16 EST)

- Fix CAMPAIGN-BUG-247: reconcile format-only delivery categories with explicit editorial scope in both source screening paths, preserving all other checklist rules.
