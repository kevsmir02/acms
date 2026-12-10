## Agent skills

### Issue tracker

Issues and specs are tracked in GitHub Issues (`kevsmir02/acms`) via the `gh` CLI. See `docs/agents/issue-tracker.md`.

### Triage labels

Uses the default five triage labels (`needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`). See `docs/agents/triage-labels.md`.

### Domain docs

Single-context layout (`GLOSSARY.md` and `docs/adr/` at the repo root). See `docs/agents/domain.md`.

## Engineering

Before scaffolding or changing the runtime, schema, authentication, tests or CI, read the [approved technical foundation](docs/engineering/technical-foundation.md). Run its scaffold acceptance checks on the first application slice. Follow the scoped issue for workflow and acceptance.

Before building, editing, or reviewing UI—components, forms, layouts, navigation, animations, theming, accessibility, or frontend performance—read and apply the [UI guidelines](docs/engineering/ui-guidelines.md).

Keep client correspondence, raw legacy evidence, production data and credentials in approved private storage. Use synthetic fixtures and sanitized requirements in tracked files, issues, logs and CI artifacts. For unresolved business rules, use a decision reference and request authorized evidence through the maintainer.
