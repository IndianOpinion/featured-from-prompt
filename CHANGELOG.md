# Changelog

All notable changes to this project are documented here. The format is
based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the
project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- README: the Composer install now works while the Packagist listing is
  pending. It adds the GitHub repository as a `vcs` source with
  `"no-api": true`, so no GitHub token is needed, and gives the steps that
  put the plugin in the site's plugins folder rather than `vendor/`:
  allowing and requiring `composer/installers`, and `installer-paths` when
  `composer.json` is not in the WordPress root (#7).

### Security

- A suggestion no person has accepted (pending, rejected, superseded or
  expired) is no longer served to visitors by core media. Core treats an
  `inherit` attachment of a published post as public, so its title,
  filename, review state and file path were listed in
  `/wp-json/wp/v2/media`, returned by `/wp-json/wp/v2/media/<id>` and shown
  on the attachment page. Users without `upload_files` now get the list
  without it, a 404 for the item, and a 404 attachment page. The
  capability can be changed with the `ffp_unreviewed_media_capability`
  filter. Accepted suggestions are unchanged (#22).

- The plugin's own URL check now refuses every numeric IPv4 spelling other
  than plain dotted decimal, including hex with letters (`0x7f.0.0.1`,
  `0xa9.0xfe.0xa9.0xfe`), mixed bases and a trailing dot, without relying
  on DNS. Hosts that are not valid IP literals but contain a colon are
  refused too. WordPress's safe request already refused these hex forms;
  this is defence in depth (#6).

## [0.1.1] - 2026-12-03

### Security

- Result downloads, redirect hops, poll URLs and the endpoint now decide
  whether an address is public from explicit tables instead of PHP's
  private and reserved range flags. Also refused now: shared address space
  (100.64.0.0/10), benchmarking (198.18.0.0/15), IETF protocol assignments
  (192.0.0.0/24), the 6to4 relay anycast (192.88.99.0/24), IPv4 multicast,
  IPv6 multicast, 6to4 (2002::/16), the NAT64 local-use prefix
  (64:ff9b:1::/48), and private or reserved IPv4 addresses written inside
  IPv6 as IPv4-mapped (including hex forms such as `::ffff:a9fe:a9fe`),
  IPv4-compatible or NAT64 (64:ff9b::/96) addresses.

## [0.1.0] - 2026-11-18

### Added

- Prompt from the post through an editable template with named variables,
  a clean-up pass, Unicode-safe length limits and a per-request override.
- `ImageProvider` adapter interface with a typed exception family, a
  configurable `generic-http` JSON adapter (one-shot or submit-then-poll)
  and an offline `fixture` adapter.
- Checks on the returned bytes: magic-number type, decode, pixel count,
  minimum size, aspect window, byte limit while downloading; optional
  centre crop and JPEG or WebP conversion.
- Pending suggestions in a protected directory with an authenticated
  preview route; Accept, Reject and Generate another; post lock warning on
  Accept; media modal picks recorded as Accept.
- Per-day and per-post caps reserved atomically before every call, kill
  switch (setting, constant, filter), provider pause on account errors,
  rate-limit and transient retry rules, crash sweep.
- One automatic attempt per post; save, publish and `ffp_request`
  triggers; `off`, `log` and `on` auto modes; backfill with `--spread`.
- Placeholder policy and placeholder detection by ID.
- Visible labels by caption or appended paragraph, without doubles.
- Retention and daily clean-up.
- Own queue table verified with `SHOW COLUMNS`; optional gen-queue,
  spend-meter and prompt-library integration.
- REST API, WP-CLI command, settings screen, block and classic editor
  panel, media library filter, Site Health test, personal data exporter
  and eraser, uninstall clean-up.
