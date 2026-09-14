# veloom Documentation

Maintainer and developer documentation for veloom, the headless WordPress connector.
Everything under `docs/` is internal material and is **excluded from the distributed
plugin** (the public package ships user-facing docs via `readme.txt` + `README.md` only).

---

## 📁 Structure

```
docs/
├── architecture/   System design & internals
├── guides/         Operational how-tos (config, releasing)
├── product/        Roadmap & feature timeline
└── premium/        Commercial: Premium backlog & license manager plan
```

### architecture/
- **[ARCHITECTURE.md](./architecture/ARCHITECTURE.md)** — System architecture overview: component breakdown, layered architecture, service interactions, data flow, and hardening notes from all audit passes.

### guides/
- **[WP_CONFIG_GUIDE.md](./guides/WP_CONFIG_GUIDE.md)** — Required/optional `wp-config.php` constants: `VELOOM_JWT_SECRET`, cache driver override, `VELOOM_LICENSE_API_BASE`, env-var injection, secret rotation.
- **[RELEASING.md](./guides/RELEASING.md)** — Release process: monthly calendar versioning (`YYYY.M.PATCH`), how the Free edition reaches `main`/WordPress.org without Premium code, pre-release checklist.

### product/
- **[ROADMAP.md](./product/ROADMAP.md)** — Product roadmap and feature timeline: completed phases, planned monthly releases, competitive matrix, milestones.

### premium/
- **[PREMIUM_BACKLOG.md](./premium/PREMIUM_BACKLOG.md)** — Premium release backlog: why Premium is not yet release-ready, open blockers, Definition of Done.
- **[LICENSE_MANAGER_PLAN.md](./premium/LICENSE_MANAGER_PLAN.md)** — License manager + commerce plan: provider decision (**Freemius** — Merchant of Record + WordPress licensing/updates), the SDK-vs-adapter integration paths, pricing/fees, licensing/activation model, security, and Definition of Done.

### Root-level
- **[SECURITY.md](../SECURITY.md)** — Security policy: supported versions, vulnerability reporting, responsible disclosure.

---

## 🎯 Getting started

**New developers:** [architecture/ARCHITECTURE.md](./architecture/ARCHITECTURE.md) → [product/ROADMAP.md](./product/ROADMAP.md) → [../SECURITY.md](../SECURITY.md).

**DevOps:** [guides/WP_CONFIG_GUIDE.md](./guides/WP_CONFIG_GUIDE.md) → [guides/RELEASING.md](./guides/RELEASING.md).

**Commercial / Premium:** [premium/LICENSE_MANAGER_PLAN.md](./premium/LICENSE_MANAGER_PLAN.md) → [premium/PREMIUM_BACKLOG.md](./premium/PREMIUM_BACKLOG.md).

---

## 📖 Quick navigation

| Document | Purpose | Audience |
|---|---|---|
| architecture/ARCHITECTURE.md | System design overview & audit history | Architects, Developers |
| guides/WP_CONFIG_GUIDE.md | Required wp-config constants | DevOps |
| guides/RELEASING.md | Release process | Maintainers |
| product/ROADMAP.md | Feature timeline & status | Everyone |
| premium/LICENSE_MANAGER_PLAN.md | Commerce + licensing plan | Maintainers |
| premium/PREMIUM_BACKLOG.md | Premium blockers & DoD | Maintainers |
| ../SECURITY.md | Security policy | Security, DevOps |

---

## 🚀 Related resources

- **Main README** — [../README.md](../README.md)
- **Source Code** — [../src/](../src/)
- **Tests** — [../tests/](../tests/)
- **Changelog** — [../CHANGELOG.md](../CHANGELOG.md)
