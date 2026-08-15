# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Initial Laravel package structure and Composer auto-discovery.
- Publishable SEP Central PC-POS configuration with secure defaults.
- Compatibility tests for package bootstrapping and configuration.
- Code formatting, static analysis, and continuous integration tooling.
- Typed Laravel configuration resolution.
- SEP protocol enums for alignment, receipts, accounts, and transactions.
- Immutable receipt data and common transaction value objects.
- OAuth password-grant authentication for the configured identity endpoint.
- Cache-backed access-token management with refresh-token support.
- Atomic locking to prevent concurrent token renewal requests.
- Authenticated transport for SEP Central PC-POS API requests without automatic retries.
- Common service response-envelope parsing.
- Structured handling for remote request validation errors.
- Typed transport, HTTP, and malformed-response exceptions.
- Unique transaction identifier retrieval.
- Typed ordinary single-account purchase requests.
- Typed RRN handling for successful purchase responses.
- Structured handling for SEP service-level operation failures.
- Receipt customization for purchase requests.
- Ordered positional shared purchases.
- IBAN/account-identifier shared purchases.
- Exact shared-amount validation without integer precision loss.
- Non-destructive transaction inquiry.
- Explicit pending-transaction cancellation.
- Documented switch response-code interpretation.
- One-time code-97 transaction reconciliation.
- Bill-payment requests and results.
- Single Purchase-ID payments.
- Government/shared Purchase-ID payments with exact allocation validation.
- Compatibility handling for known SEP shared Purchase-ID wire-key spellings.
- Laravel facade backed by the same PC-POS client contract used for dependency injection.
- Opt-in operation lifecycle events with data-minimal payloads.
- Opt-in safe Laravel logging for operation status.
- Isolation of observability failures from financial operation control flow.
- Strict `PcPosClient` fake for application tests.
- FIFO fake responses and in-memory call inspection.
- Reusable synthetic PC-POS fixtures for common result and failure scenarios.
- `SepPcPos::fake()` support for facade and container-based tests.
