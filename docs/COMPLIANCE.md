# Compliance Readiness

## Current state
- Market configured for Saudi Arabia.
- Currency configured as SAR.
- Storefront defaults to catalog/inquiry mode.
- No live payment, shipping, tax invoice, or consumer checkout integration is enabled.
- No registration numbers, tax IDs, license claims, contact details, or certificates are fabricated.

## Responsibility boundary
The merchant owns commercial/legal facts, registrations, licensing, product eligibility, and policy approval. The development team implements the technical controls and integrations based on verified information and approved requirements.

## Release blockers
These blockers gate production activation only. They do not block building and
testing the commerce flow (cart, guest checkout, orders, payment structure with
the Fake Provider) in development. Legal and commercial responsibility rests
with the merchant owner; engineering is responsible for implementing the
technical controls and integrations. Owner decisions do not override mandatory
regulatory requirements or mandatory security controls. No cancellation/returns
policy may conflict with consumer rights; official Saudi sources are checked
before activation and no unverified compliance is claimed. Personal-data
protection applies to the current inquiry mode as well. A prepared production
environment (security hardening, backup and tested restore) is a precondition
for activating any real commercial operation.

Before enabling direct commerce, obtain and verify applicable evidence for:
1. Commercial registration and business activity.
2. E-commerce store documentation and domain ownership requirements.
3. VAT registration status and tax treatment.
4. E-invoicing applicability and integration path.
5. Product-specific conformity/food-contact requirements where applicable.
6. Consumer terms, cancellation, returns, refunds, delivery, privacy and complaint handling.
7. Payment and shipping provider contracts and credentials.

See `SAUDI-COMPLIANCE.md` for the detailed checklist and official authority links. This document is a technical tracking record, not legal advice or a compliance certificate.
