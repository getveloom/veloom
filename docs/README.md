# veloom Documentation

Welcome to the comprehensive documentation for veloom, the gold-standard headless WordPress connector.

---

## 📚 Documentation Structure

### Core Documentation

- **[ARCHITECTURE.md](./ARCHITECTURE.md)** — System architecture overview
  - Component breakdown
  - Layered architecture
  - Service interactions
  - Data flow diagrams

- **[ROADMAP.md](./ROADMAP.md)** — Product roadmap and feature timeline
  - Completed phases (v1.6.5 through v2.0.0)
  - Planned features (v2.1.0 - v2.4.0)
  - Competitive matrix
  - Timeline and milestones

- **[SECURITY.md](./SECURITY.md)** — Security policies and best practices
  - Supported versions
  - Vulnerability reporting process
  - Security design notes
  - Responsible disclosure policy

- **[WP_CONFIG_GUIDE.md](./WP_CONFIG_GUIDE.md)** — Required `wp-config.php` constants
  - `VELOOM_JWT_SECRET` — JWT signing secret (must NOT be in database)
  - Cache driver override
  - Environment variable injection patterns
  - Secret rotation procedure

### Audit & Quality Assurance

- **[audit/](./audit/)** — Comprehensive architecture and security audit
  - [ARCHITECTURE_AUDIT_REPORT.md](./audit/ARCHITECTURE_AUDIT_REPORT.md) — Deep-dive technical audit
  - [CRITICAL_SECURITY_ISSUES.md](./audit/CRITICAL_SECURITY_ISSUES.md) — Security vulnerabilities & fixes
  - [README.md](./audit/README.md) — Audit guide and remediation checklist

---

## 🎯 Getting Started

### For New Developers
1. Start with [ARCHITECTURE.md](./ARCHITECTURE.md)
2. Review [ROADMAP.md](./ROADMAP.md) for feature context
3. Check [SECURITY.md](./SECURITY.md) for security guidelines

### For Security Teams
1. Read [SECURITY.md](./SECURITY.md)
2. Review [audit/CRITICAL_SECURITY_ISSUES.md](./audit/CRITICAL_SECURITY_ISSUES.md)
3. Follow remediation checklist in [audit/README.md](./audit/README.md)

### For Architects
1. Study [ARCHITECTURE.md](./ARCHITECTURE.md)
2. Review [audit/ARCHITECTURE_AUDIT_REPORT.md](./audit/ARCHITECTURE_AUDIT_REPORT.md)
3. Reference [ROADMAP.md](./ROADMAP.md) for future planning

### For Project Managers
1. Check [ROADMAP.md](./ROADMAP.md) for timeline
2. Review [audit/README.md](./audit/README.md) for remediation schedule
3. Track [SECURITY.md](./SECURITY.md) compliance

---

## 📖 Quick Navigation

| Document | Purpose | Audience | Time |
|---|---|---|---|
| ARCHITECTURE.md | System design overview | Architects, Developers | 30 min |
| ROADMAP.md | Feature timeline & status | Everyone | 15 min |
| SECURITY.md | Security policies | Security, DevOps | 10 min |
| audit/ | Quality audit findings | Architects, Security | 1-2 hours |

---

## 🔄 Documentation Maintenance

- **ARCHITECTURE.md** — Updated when major architecture changes occur
- **ROADMAP.md** — Updated quarterly or when phases complete
- **SECURITY.md** — Updated when policies or processes change
- **audit/** — Updated annually or after major vulnerabilities

---

## 🚀 Related Resources

- **Main README** — [../../README.md](../README.md)
- **Source Code** — [../src/](../src/)
- **Tests** — [../tests/](../tests/)
- **Changelog** — [../CHANGELOG.md](../CHANGELOG.md)

---

**Last Updated:** August 26, 2026  
**veloom Version:** 2.0.0-phase28
