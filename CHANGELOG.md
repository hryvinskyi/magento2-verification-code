# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.1] - 2026-12-16

### Fixed
- On a store with compiled dependency injection (production mode) every code and link token was refused as already
  used, right after it was issued. A code nobody has used is accepted again.

## [1.0.0] - 2026-12-02

### Added
- `Api\VerificationCodesInterface` (`@api`): issue a one-time numeric code (6 to 8 digits) for a purpose and a
  subject, with a lifetime (at least 60 seconds), an entry limit (at least 1) and an optional one-time link token; verify
  a code, check a link token without using it up, verify a link token, and invalidate the unused codes of a purpose and
  a subject. Issuing replaces every unused code of the same purpose and subject. Each entry is counted before the
  code is compared, so requests racing on one challenge compare at most as many codes as it allows. Using either the
  code or its link token uses up both.
- `Api\VerificationStatus` (`@api`): the closed set of answers — `verified`, `wrong`, `expired`, `exhausted`,
  `unknown`.
- `Api\KeyedHasherInterface` (`@api`): HMAC-SHA256 under the installation's deployment keys (`crypt/key`), newest
  key for new hashes, every key for matching and lookups, so hashes survive a key rotation.
- Table `hryvinskyi_verification_code`: codes and link tokens are kept only as keyed hashes, a code bound to its
  challenge id and a token to its purpose.
- Cron job `hryvinskyi_verification_code_purge` (daily, 03:17): deletes the codes that expired, or were used, more
  than 24 hours ago.
