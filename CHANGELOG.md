# Changelog

All notable changes to `monkeyslegion-live` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- The runtime script, inline bootstrap, and optional Live styles can use the response CSP nonce.
- CDN mode uses MonkeysJS 2.0.0, which bundles the CSP-safe expression interpreter by default.

## [1.0.0-alpha] - 2026-05-26

### Added

- `LiveComponent` base class with full lifecycle hooks (mount, hydrate, dehydrate, rendering, rendered)
- `#[State]` attribute with persist, url, readonly, and defer modifiers
- `#[Prop]` attribute for immutable parent-passed properties
- `#[Action]` attribute with confirm and renderless modifiers
- `#[Computed]` attribute with per-request memoization and optional cross-request caching
- `#[On]` attribute for inter-component event listening
- `Snapshot` class with HMAC signing/verification via `monkeyslegion-encryption`
- `StateSerializer` with support for scalars, enums, entities, arrays, and `LiveSerializable`
- `Morph` server-side DOM diff engine with keyed reconciliation
- `ComponentRegistry` for reflection-based metadata discovery and caching
- `LiveMiddleware` PSR-15 middleware for the `/_live` action endpoint
- `LiveResponseBuilder` for standardized wire protocol responses
- `LiveDirectiveProvider` with `@live`, `@liveScripts`, `@liveStyles` MLView directives
- `WithValidation` concern for live per-keystroke server-side validation
- `WithFileUploads` concern for chunked file uploads with progress
- `Broadcasts` concern for real-time push via `monkeyslegion-sockets`
- `Streams` concern for token-by-token AI rendering via `monkeyslegion-apex`
- `LiveTest` PHPUnit harness with fluent assertion API
- CLI commands: `make:live`, `live:list`, `live:assets`
- Full security model: HMAC snapshots, action-only routing, readonly enforcement, CSRF
