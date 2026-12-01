# Contributing to veloom

Thanks for taking the time to contribute. veloom is fully open source under GPL-3.0-or-later and welcomes pull requests, bug reports, and feature suggestions.

---

## Quick start

```bash
git clone https://github.com/getveloom/veloom.git
cd veloom
composer install
vendor/bin/phpunit          # 582 tests
vendor/bin/phpstan analyse  # PHPStan level 7
vendor/bin/phpcs            # PHPCS / PSR-12
```

Requires PHP 8.3+ and Composer.

---

## Workflow

1. **Fork** the repository and create a branch from `development` — never from `main`.
   ```bash
   git checkout development
   git checkout -b fix/my-fix   # or feat/my-feature
   ```

2. **Make your changes.** Keep commits small and focused.

3. **Verify** everything passes before opening a PR:
   ```bash
   vendor/bin/phpunit --no-coverage
   vendor/bin/phpstan analyse --memory-limit=1G
   vendor/bin/phpcs --standard=phpcs.xml.dist
   ```

4. **Open a pull request** against `development` (not `main`). Fill in the PR description — what changed and why.

5. A maintainer will review and merge. `main` is updated only via release branches.

---

## Commit messages

We use [Conventional Commits](https://www.conventionalcommits.org/):

```
feat: add support for X
fix: resolve Y in Z
chore: update dependencies
docs: clarify installation step
```

A breaking change gets a `!` suffix and a `BREAKING CHANGE:` footer:
```
chore!: remove premium tier
```

---

## Code style

- **PHP**: PSR-12, enforced by PHPCS (`phpcs.xml.dist`). Run `vendor/bin/phpcbf` to auto-fix spacing.
- **PHPStan**: level 7 — no new errors. Add `phpcs:ignore` with an explanation if a suppression is genuinely needed.
- **Tests**: add or update tests for every bug fix and new feature. PHPUnit 12, attributes only (`#[Test]`, `#[DataProvider]`).

---

## Reporting bugs

Open a [GitHub Issue](https://github.com/getveloom/veloom/issues) with:
- WordPress and PHP versions
- Steps to reproduce
- Expected vs actual behaviour

For security vulnerabilities please follow the process in [SECURITY.md](./SECURITY.md) instead of opening a public issue.

---

## License

By contributing you agree that your code will be licensed under GPL-3.0-or-later, the same license as the project.
