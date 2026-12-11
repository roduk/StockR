# Releasing StockR

For maintainers. Releases are built and published by
`.github/workflows/release.yml` when a version tag is pushed.

## Version numbers

StockR uses [Semantic Versioning](https://semver.org). See the top of
[CHANGELOG.md](../CHANGELOG.md) for what counts as major, minor and patch.

## Branches

- `main` is always releasable. Work happens on short-lived branches and
  comes in through pull requests.
- To fix an older major version, branch `1.x` from its last tag and release
  patches from there.

## Steps

1. Make sure `main` is green on the Tests workflow.
2. In `CHANGELOG.md`, rename `## [Unreleased]` to `## [1.2.0] - YYYY-MM-DD`,
   add a fresh empty `## [Unreleased]` above it, and update the compare links
   at the bottom.
3. Set `VERSION` to `1.2.0`. The Settings page shows it, and the Release
   workflow stops if it does not match the tag.
4. Commit: `git commit -s -am "Release 1.2.0"`.
5. Tag and push:

   ```bash
   git tag -a v1.2.0 -m "StockR 1.2.0"
   git push origin main v1.2.0
   ```

6. The Release workflow runs the tests, builds
   `stockr-v1.2.0.tar.gz` and `.zip` (with `vendor/` and `public/build/`
   included, `tests/` left out), and publishes a GitHub release with that
   version's changelog section as its notes.

If the workflow fails, fix the problem, delete the tag
(`git push --delete origin v1.2.0 && git tag -d v1.2.0`) and tag again.

## Security releases

1. Fix the problem in a private fork or a draft
   [security advisory](https://github.com/roduk/StockR/security/advisories).
2. Release it as a patch version as above.
3. Publish the advisory, crediting the reporter unless they asked not to be.
