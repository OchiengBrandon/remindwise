# M02 — Settings & feature flags

Milestone branch `m02-settings` · spec 02. Stacked on `m01-foundation` (PR https://github.com/OchiengBrandon/remindwise/pull/1) while CI cannot run (D-028); retarget to `main` once M01 merges.

### Tasks
- [x] T01 `feat(settings): setting_definitions/values/history migrations + models`
- [ ] T02 `feat(settings): SettingsService resolution chain with typed casters`
- [ ] T03 `feat(settings): cache strategy per runtime mode with bust on write`
- [ ] T04 `feat(settings): secret handling (encrypt, mask, never serialise)`
- [ ] T05 `feat(settings): Pennant SettingsFeatureDriver + feature middleware`
- [ ] T06 `feat(settings): CoreSettingsSeeder with all platform/tenant definitions`
- [ ] T07 `feat(settings-ui): generic settings screen (groups, search, scope switcher, source badges, override/reset)`
- [ ] T08 `feat(settings-ui): history drawer, import/export JSON, test-action hooks`
- [ ] T09 `refactor(core): replace any config/literal usages with Settings reads (branding, locale, timezone, product name)`
- [ ] T10 `test(settings): precedence, scopes_allowed, secrets masking, cache bust`
