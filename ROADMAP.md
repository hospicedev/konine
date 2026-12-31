# Konine Roadmap

Konine is **actively maintained**. Stability for existing applications comes first, and the project also accepts feature requests and implements requested enhancements.

## Scope of Work

Ongoing work covers:
- PHP version compatibility fixes (deprecations, removed functions, type changes)
- Security patches
- Bug fixes for existing functionality
- CI/tooling updates
- Documentation updates
- Requested enhancements and new features, tracked via GitHub issues

Stability is the priority: **all enhancements and new features must be built in a backwards-compatible manner.** Existing applications must continue to work without changes, and new behaviour is kept opt-in where it could affect them.

## Version Plan

### 3.4.x — PHP 8.4 Compatibility (Security Fixes)

Branched from Koseven 3.3.10. The primary goal is to ensure the framework runs cleanly on PHP 8.1–8.4.

- Fix deprecation warnings and removed functions
- Update CI matrix to PHP 8.1–8.4
- Upgrade dev dependencies (PHPUnit, etc.) for PHP 8.x compatibility
- Security patches as needed

Now that 3.5.0 is released, 3.4.x receives security fixes until 31 December 2028 (see the [security policy](SECURITY.md)). They're released as patch versions from the `3.4.x` maintenance branch, with fixes backported from `master` (see [Branches and Releases](CONTRIBUTING.md#branches-and-releases)).

### 3.5.x — PHP 8.5 Support (Current)

Adds PHP 8.5 support while keeping PHP 8.4 as the minimum. Tracked in [#17](https://github.com/hospicedev/konine/issues/17).

- Fix PHP 8.5 deprecations without breaking PHP 8.4
- Update CI matrix to PHP 8.4 and 8.5

**Patch versions** (3.5.1, 3.5.2, ...) are released for security fixes and bug fixes.

### Future Minor Versions

A new minor version (e.g. 3.6.0) is cut when requested enhancements or new features are ready to ship, or when a future PHP version introduces breaking changes that require further compatibility work.

## Planned & Requested Enhancements

These have been requested and are candidates for an upcoming minor release. Track and discuss them on the issue tracker:

- **Response streaming** — stream `Response` output rather than buffering it in full.
- **CSRF protection** — first-class cross-site request forgery protection helpers.

Have a request? [Open a feature request](https://github.com/hospicedev/konine/issues/new?template=feature_request.md) and we will discuss scope before any code is written.

## End of Life

Konine will be maintained until:
- PHP 9 reaches end of life, **or**
- The maintainers are no longer able to continue

## Tracked Work

For open issues and planned work, see:
https://github.com/hospicedev/konine/issues

The main tracking issue for the PHP 8.x compatibility work is:
https://github.com/hospicedev/konine/issues/2
