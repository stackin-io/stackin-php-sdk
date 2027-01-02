# Changelog

## v0.37.0 — 2027-01-02

### Features
- **items:** imagens de item (#107)

## v0.36.0 — 2026-12-31

### Features
- **nfe:** accept the carrier in Transport (#104)

### Docs
- **nfe:** describe supplyPlaceIndicator as reserved (#102)

## v0.35.1 — 2026-12-31

### Bug Fixes
- **nfse:** accept NFS-e access keys with letters (#99)

## v0.35.0 — 2026-12-29

### Features
- **oauth:** OAuth credential with automatic token refresh (#94)

### Chores
- **platform:** restore platform.toml (#90) (#92)
- **platform:** remove platform.toml (#90) (#91)

## v0.34.0 — 2026-12-25

### Features
- **company:** received sync, CPF address setting and document counter updates (#87) (#88)

## v0.33.1 — 2026-12-08

### Docs
- improve search discoverability of the php SDK (#85)

### Chores
- remove internal references (#83)

## v0.33.0 — 2026-12-07

### Features
- optional NF-e and NFS-e fiscal fields (#80)

## v0.32.0 — 2026-12-03

### Features
- **clients:** methods for the public read routes of the API 0.75.0 (#77)

## v0.31.0 — 2026-12-03

### Features
- **webhooks:** update the events of an endpoint (#73) (#74)

### Docs
- **readme:** name the new API keys menu path (#72)

### CI
- **conventional-commit:** name the job conventional-commit, the check the platform requires

## v0.30.0 — 2026-11-25

### Features
- NBS reduction fields, contingency moment and reason, Accept-Language on classify and received (#67)

### Docs
- received sync object, classify origin answer and the new NBS fields (#67)

### CI
- **publish:** build and publish the release tag, commit nothing back (#64)
- **publish:** publish when a release is deployed (#64)

### Chores
- **platform:** declare scopes and the deploy targets the platform observes

## v0.28.0 — 2026-11-24

### Features
- **address:** stateRegistration for the recipient IE #56
- **webhooks:** list the integration.* events #55

### Docs
- **readme:** stateRegistration and the integration events #55 #56

## v0.27.0 — 2026-11-24

### Features
- **nfse:** DPS fields on the issuance request #57
- **company:** NFS-e settings in fiscal fields #57
- **reference:** nbsSuggestions for a service code #57

### Docs
- **readme:** document the NFS-e DPS fields and nbsSuggestions #57

### Tests
- **nfse:** cover DPS fields, company settings and NBS suggestions #57

## v0.26.0 — 2026-11-24

### Features
- **company:** blockActivityMismatch on update() #58
- **items:** nbs on NFS-e lines and catalog items #58
- **invoice:** warnings on issue() and acceptLanguage on issue() and validate() #58

### Bug Fixes
- **invoice:** treat an empty acceptLanguage as unset #58

### Tests
- nbs, warnings, acceptLanguage and blockActivityMismatch #58

## v0.25.0 — 2026-11-23

### Features
- NF-e sale terms, product weights and catalog weights/IBS-CBS (#53)

### Bug Fixes
- check weights on Items::update, drop checks outside the contract (#53)
- catalog item weights take at most 6 decimal places (#53)
- volume weights take at most 3 decimal places (#53)

### Style
- wrap Payment docblock (#53)

## v0.24.0 — 2026-11-22

### Features
- validate, consultByDps, receivedXml and structured error fields (#51)

## v0.23.0 — 2026-11-22

### Features
- **reference:** calculateIbsCbs with typed results
- **company:** simples_apuracao_ibs_cbs fiscal field
- **ibs-cbs:** optional rates and operation_indicator on the item group

### Docs
- **readme:** IBS/CBS simulation and the NFS-e ibs_cbs shape
- **issue:** client_id also fills the recipient's e-mail and phone

## v0.22.1 — 2026-11-22

### Docs
- **readme:** client email and phone are written into the fiscal document

## v0.22.0 — 2026-11-22

### Features
- add clientEmail and clientPhone to issue()

### Docs
- document clientEmail and clientPhone

### Tests
- cover client contact fields on issue()

## v0.21.0 — 2026-11-22

### Features
- **items:** create() and upsert(), arrays like Clients, ItemAlreadyExistsError, ITEM_TAX_REGIME_MISMATCH
- **items:** items catalog resource and item_id on issue

### Bug Fixes
- **items:** unitPrice takes a decimal string and is sent as one

### Style
- **items:** wrap two lines over 100 characters

### Chores
- **gitignore:** block certificate, key and .env files

## v0.20.0 — 2026-11-21

### Features
- **company:** update() fixes the issuer address and fiscal fields

### Docs
- **readme:** Company::update() and the readiness breakdown

## v0.19.0 — 2026-11-20

### Features
- **invoice:** stats(), rejection(), classify() and invalidations()
- **invoice:** contingency on issue()
- **client:** readiness() on every client
- **reference:** cities() on FiscalReference
- **webhooks:** Webhooks client — create, list, delete and deliveries

### Bug Fixes
- **invoice:** escape invoiceId in the submissions and rejection paths

### Docs
- **readme:** readiness, rejection, classification, cities, webhooks and contingency

### Tests
- **invoice:** public routes, contingency and webhooks

## v0.18.0 — 2026-11-18

### Features
- **invoice:** externalReference and fields filters on history() (#38)
- **invoice:** syncReceived() for POST /received-invoices/sync (#38)
- **client:** usage() with a typed Usage model (#38)
- **errors:** PaymentRequired, RateLimited, ClientInactive and ClientNotFound (#38)

### Docs
- PDF for NF-e and NFS-e, received sync, pricing, usage and errors (#38)

## v0.17.0 — 2026-11-17

### Features
- **clients:** clients resource and client_id on issue

### Docs
- **readme:** saved clients section

## v0.16.0 — 2026-11-17

### Features
- **br:** add IbsCbs group with rate reductions

## v0.15.0 — 2026-11-16

### Features
- **client:** X-Stackin-Company, companies() and typed company errors (#33)

### Docs
- **readme:** company selection, companies() and the company errors (#33)

### Tests
- **client:** company header, companies() and the three company errors (#33)

## v0.14.0 — 2026-11-15

### Features
- **invoice:** discount, issuedAt, purpose, direction, referenced keys and export on issue()
- **product:** fuel group under br.fuel
- **address:** country code and name for a buyer abroad

### Bug Fixes
- **product:** layout groups go under br.extra_groups

### Docs
- **readme:** discount, issuedAt, returns, buyers abroad and fuel

## v0.13.0 — 2026-11-15

### Features
- **product:** validate the RECOPI check digits

### Bug Fixes
- **product:** anchor the RECOPI pattern at the absolute end

## v0.12.0 — 2026-11-15

### Features
- **client:** externalReference on issue(), cityCode optional on an NF-e address

### Docs
- **client:** document externalReference and an optional cityCode

## v0.11.0 — 2026-11-15

### Features
- **invoice:** require recipient address for retained ISS on NFS-e
- **invoice:** require a 44-digit NF-e key on correct()
- **product:** validate the GTIN check digit
- **invoice:** reject non-latin1 text on NF-e before sending
- **validation:** mirror NF-e XSD 4.00 field rules locally

### Bug Fixes
- **invoice:** refuse only text the NF-e cannot carry
- **invoice:** accept an alphanumeric CNPJ in the correct() key
- **invoice:** require a complete address for retained ISS on NFS-e
- **product:** accept only 8-digit NCM or 00

### Docs
- **invoice:** say which correct() cases stay an API 409

### CI
- **lint:** pass src and tests to phpcs explicitly

### Chores
- **platform:** add project manifest

# Changelog — stackin (PHP SDK)

## 0.1.2

### Fixed
- `examples/nfe` sent an incomplete `recipient_address` (state only) — NFE now requires the full address.

### Added
- `examples/nfe/` and `examples/nfse/` — one script per field variant, replacing the two catalog examples.
- Full PHPUnit coverage for `Address`, `Br\Product`, error types, `DocumentType`, and the remaining `Invoice` branches.

## 0.1.1

### Added
- `Br\Product.serviceCode`/`serviceDiscount`/`taxRetained`/`observations` (NFSE-only fields).
- `series`/`number` on `issue()` for manual or auto-calculated NFe/NFSe numbering.

## 0.1.0

### Added
- `Invoice` — `issue()`/`consult()`/`cancel()`, HTTP client for the platform. Defaults to `https://sdk.stackin.io`; `STACKIN_BASE_URL` overrides it.
- `Br\Product` — line item (`description`/`amount` universal, `ncm`/`cfop`/tax array Brazil-specific, required for NFE).
- `Address`.
- `ApiError`, `ConnectionFailedError`, `InvoiceError`.
