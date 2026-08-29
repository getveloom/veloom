# veloom Documentation

Welcome to the documentation for veloom, the gold-standard headless WordPress connector.

---

## 📚 Documentation Structure

- **[ARCHITECTURE.md](./ARCHITECTURE.md)** — System architecture overview
  - Component breakdown
  - Layered architecture
  - Service interactions
  - Data flow diagrams

- **[ROADMAP.md](./ROADMAP.md)** — Product roadmap and feature timeline
  - Completed phases (through Phase 29, shipped in `2026.9.0`)
  - Planned monthly releases (`2026.10.0` onward)
  - Competitive matrix
  - Timeline and milestones

- **[WP_CONFIG_GUIDE.md](./WP_CONFIG_GUIDE.md)** — Required `wp-config.php` constants
  - `VELOOM_JWT_SECRET` — JWT signing secret (must NOT be in database)
  - Cache driver override
  - Environment variable injection patterns
  - Secret rotation procedure

- **[RELEASING.md](./RELEASING.md)** — Release process
  - Monthly calendar versioning (`YYYY.M.PATCH`)
  - How the Free edition reaches `main`/WordPress.org without Premium code
  - Pre-release checklist

- **[PREMIUM_BACKLOG.md](./PREMIUM_BACKLOG.md)** — Premium release backlog
  - Why Premium is not yet release-ready
  - Open blockers (licensing server, purchase flow, update server, tests)
  - Definition of Done for a Premium release

- **[LICENSE_MANAGER_PLAN.md](./LICENSE_MANAGER_PLAN.md)** — License manager implementation plan
  - The server contract the existing plugin client already expects
  - Cloud (Lemon Squeezy) vs self-hosted (EDD) options + recommendation
  - Data model, purchase flow, update server, security, test plan
  - Step-by-step build order and Definition of Done

- **[SECURITY.md](../SECURITY.md)** — Security policy
  - Supported versions
  - Vulnerability reporting process
  - Responsible disclosure policy

---

## 🎯 Getting Started

### For New Developers
1. Start with [ARCHITECTURE.md](./ARCHITECTURE.md)
2. Review [ROADMAP.md](./ROADMAP.md) for feature context
3. Check [SECURITY.md](../SECURITY.md) for security guidelines

### For Architects
1. Study [ARCHITECTURE.md](./ARCHITECTURE.md)
2. Reference [ROADMAP.md](./ROADMAP.md) for future planning

### For Project Managers
1. Check [ROADMAP.md](./ROADMAP.md) for timeline
2. Track [SECURITY.md](../SECURITY.md) compliance

---

## 📖 Quick Navigation

| Document | Purpose | Audience | Time |
|---|---|---|---|
| ARCHITECTURE.md | System design overview | Architects, Developers | 30 min |
| ROADMAP.md | Feature timeline & status | Everyone | 15 min |
| WP_CONFIG_GUIDE.md | Required wp-config constants | DevOps | 10 min |
| SECURITY.md | Security policy | Security, DevOps | 10 min |

---

## 🚀 Related Resources

- **Main README** — [../README.md](../README.md)
- **Source Code** — [../src/](../src/)
- **Tests** — [../tests/](../tests/)
- **Changelog** — [../CHANGELOG.md](../CHANGELOG.md)

---

**Last Updated:** September 1, 2026
**veloom Version:** 2026.9.0
