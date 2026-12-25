<?php

declare(strict_types=1);

namespace Stackin;

use DateTimeInterface;
use Stackin\Br\Check;
use Stackin\Br\Decimals;
use Stackin\Errors\InvoiceError;
use stdClass;

/**
 * The issuer itself: fixes what readiness() reports missing, and reads
 * what the company may fill, where its numbering stands and which apps
 * act for it. The owner also sets the next document number.
 *
 * Company data, so every method takes $company for one call over the
 * client's own. update() and setDocumentCounter() need company:write on an
 * OAuth credential; the reads need invoice:read.
 */
final class Company extends Client
{
    /**
     * The address keys PATCH /company accepts. There is no complement, and
     * state changes only in the dashboard: it decides the authorizer.
     */
    private const ADDRESS_KEYS = [
        'street',
        'number',
        'neighborhood',
        'municipality_code',
        'municipality_name',
        'zip_code',
    ];

    private const FISCAL_KEYS = [
        'tax_regime',
        'simples_nacional',
        'simples_apuracao',
        'simples_apuracao_ibs_cbs',
        'state_registration',
        'service_code',
        'approximate_tax_simples_percent',
        'approximate_tax_federal_percent',
        'approximate_tax_state_percent',
        'approximate_tax_municipal_percent',
        'iss_rate',
        'municipal_registration',
        'special_tax_regime',
        'nfse_recipient_cpf_address',
    ];

    private const MAX_DOCUMENT_NUMBER = 999_999_999;

    /** The percentage settings: lowest value, whether it is excluded, highest. */
    private const PERCENT_SETTINGS = [
        'approximate_tax_simples_percent' => [0.0, false, 99.99],
        'approximate_tax_federal_percent' => [0.0, false, 100.0],
        'approximate_tax_state_percent' => [0.0, false, 100.0],
        'approximate_tax_municipal_percent' => [0.0, false, 100.0],
        'iss_rate' => [0.0, true, 5.0],
    ];

    /** The fiscal fields with a fixed enumeration, and its values. */
    private const FISCAL_CODES = [
        'tax_regime' => ['1', '2', '3', '4'],
        'simples_nacional' => ['1', '2', '3'],
        'simples_apuracao' => ['1', '2', '3'],
        'simples_apuracao_ibs_cbs' => ['1', '3'],
        'special_tax_regime' => ['0', '1', '2', '3', '4', '5', '6', '9'],
        'nfse_recipient_cpf_address' => ['1', '0'],
    ];

    /** The coded fiscal fields an empty string clears. */
    private const CLEARABLE_CODES = ['special_tax_regime', 'nfse_recipient_cpf_address'];

    /**
     * Fixes the issuer's address and, for the company owner, its fiscal
     * fields (PATCH /company).
     *
     * $address takes street, number, neighborhood, municipality_code (the
     * 7-digit IBGE code of a city in the company's state), municipality_name
     * (derived from the code when left out) and zip_code (8 digits, a mask
     * accepted). $fiscalFields takes tax_regime (CRT 1-4), simples_nacional
     * (1-3), simples_apuracao (1-3), simples_apuracao_ibs_cbs (1 or 3),
     * state_registration and service_code, and for the NFS-e
     * approximate_tax_simples_percent (0 to 99.99), approximate_tax_federal_percent,
     * approximate_tax_state_percent and approximate_tax_municipal_percent (0 to
     * 100), iss_rate (above 0, at most 5; two decimals, a comma accepted),
     * municipal_registration (up to 15 letters or digits),
     * special_tax_regime (0, 1, 2, 3, 4, 5, 6 or 9) and
     * nfse_recipient_cpf_address ('1' sends the address of a recipient
     * identified by CPF, the default; '0' leaves it out). Those eight are cleared
     * by an empty string; null leaves them alone. Anyone but the owner is
     * refused with an ApiError 403. Any other key is refused here, before the
     * call. Null values are left out, and a call with nothing changes nothing
     * and answers the company as it is.
     *
     * $blockActivityMismatch (owner only) true makes the API refuse an
     * issuance with MEI_ACTIVITY_NOT_ALLOWED or ACTIVITY_NOT_REGISTERED as a
     * 422 instead of a warning; false turns it back off. It is sent only when
     * not null.
     *
     * $receivedSyncEnabled (owner only) false stops every read of received
     * NF-e: nothing new is stored or billed, and the notes already received
     * stay listed. true resumes from where it stopped.
     *
     * Returns every readiness() field plus address and fiscal_fields as
     * stored, so it says whether the company can issue now.
     *
     * @param array<string, string|null>|null $address
     * @param array<string, string|null>|null $fiscalFields
     * @return array<string, mixed>
     */
    public function update(
        ?array $address = null,
        ?array $fiscalFields = null,
        ?string $company = null,
        ?bool $blockActivityMismatch = null,
        ?bool $receivedSyncEnabled = null,
    ): array {
        $payload = [];

        if ($blockActivityMismatch !== null) {
            $payload['block_activity_mismatch'] = $blockActivityMismatch;
        }

        if ($receivedSyncEnabled !== null) {
            $payload['received_sync_enabled'] = $receivedSyncEnabled;
        }

        $address = self::group('address', $address, self::ADDRESS_KEYS);
        if ($address !== []) {
            $code = $address['municipality_code'] ?? null;
            if ($code !== null && preg_match('/^[0-9]{7}$/', $code) !== 1) {
                throw new InvoiceError('municipality_code must be the 7-digit IBGE code');
            }
            if (isset($address['zip_code'])) {
                $digits = (string) preg_replace('/[\s.\-]/', '', $address['zip_code']);
                if (preg_match('/^[0-9]{8}$/', $digits) !== 1) {
                    throw new InvoiceError('zip_code must be the 8-digit CEP');
                }
                $address['zip_code'] = $digits;
            }
            $payload['address'] = $address;
        }

        $fiscal = self::group('fiscal_fields', $fiscalFields, self::FISCAL_KEYS);
        if ($fiscal !== []) {
            $fiscal = self::nfseSettings($fiscal);
            foreach (self::FISCAL_CODES as $key => $allowed) {
                if (
                    isset($fiscal[$key])
                    && ($fiscal[$key] !== '' || !in_array($key, self::CLEARABLE_CODES, true))
                    && !in_array($fiscal[$key], $allowed, true)
                ) {
                    throw new InvoiceError(
                        "{$key} must be one of " . implode(', ', $allowed),
                    );
                }
            }
            $payload['fiscal_fields'] = $fiscal;
        }

        /** @var array<string, mixed> */
        return $this->request(
            'PATCH',
            '/company',
            json: $payload === [] ? new stdClass() : $payload,
            company: $company,
        );
    }

    /**
     * Which NFS-e request fields and company settings this company may
     * fill, in the credential's environment, from the checks an issuance
     * runs.
     *
     * $serviceCode takes '1.07', '01.07.00' or '010700' and defaults to
     * the company's own; $competenceDate (a date, or Y-m-d text) defaults
     * to today in the company's city. A code the API refuses is a 422.
     *
     * @return array<string, mixed>
     */
    public function nfseProfile(
        ?string $serviceCode = null,
        DateTimeInterface|string|null $competenceDate = null,
        ?string $company = null,
    ): array {
        $query = [];
        if ($serviceCode !== null) {
            $query['service_code'] = $serviceCode;
        }
        if ($competenceDate !== null) {
            $query['competence_date'] = $competenceDate instanceof DateTimeInterface
                ? $competenceDate->format('Y-m-d')
                : $competenceDate;
        }

        return $this->request('GET', '/company/nfse-profile', query: $query, company: $company);
    }

    /**
     * Where the automatic numbering stands: the number the next document
     * will take, per document type and serie.
     *
     * @return list<array<string, mixed>>
     */
    public function documentCounters(?string $company = null): array
    {
        return $this->requestList('/company/document-counters', company: $company);
    }

    /**
     * Sets the number the next document of a type and serie will take, for
     * a company whose numbers were already used elsewhere.
     *
     * $nextNumber (1 to 999999999) replaces the current one, higher or
     * lower, and is not checked against the authority. $series has 1 to 3
     * characters. The counter is shared by homologation and production.
     * Anyone but the company owner is refused with an ApiError 403.
     *
     * @return array<string, mixed> the counter as stored
     */
    public function setDocumentCounter(
        DocumentType $documentType,
        int $nextNumber,
        string $series = '1',
        ?string $company = null,
    ): array {
        if (preg_match('/^.{1,3}$/su', $series) !== 1) {
            throw new InvoiceError('series must have 1 to 3 characters');
        }

        if ($nextNumber < 1 || $nextNumber > self::MAX_DOCUMENT_NUMBER) {
            throw new InvoiceError('nextNumber must be from 1 to ' . self::MAX_DOCUMENT_NUMBER);
        }

        return $this->request(
            'PUT',
            '/company/document-counters',
            json: [
                'document_type' => $documentType->value,
                'series' => $series,
                'next_number' => $nextNumber,
            ],
            company: $company,
        );
    }

    /**
     * The apps currently authorized on the company in the credential's
     * environment, with their scopes and expiry. Who approved each one is
     * dashboard-only.
     *
     * @return list<array<string, mixed>>
     */
    public function connectedApps(?string $company = null): array
    {
        return $this->requestList('/company/connected-apps', company: $company);
    }

    /**
     * @param array<string, string> $fiscal
     * @return array<string, string>
     */
    private static function nfseSettings(array $fiscal): array
    {
        foreach (self::PERCENT_SETTINGS as $key => [$low, $open, $high]) {
            if (!isset($fiscal[$key])) {
                continue;
            }
            $text = str_replace(',', '.', trim($fiscal[$key]));
            if ($text === '') {
                $fiscal[$key] = '';
                continue;
            }
            $number = Decimals::format($text, $key, 2);
            $value = (float) $number;
            if ($value < $low || ($open && $value <= $low) || $value > $high) {
                throw new InvoiceError(
                    "{$key} must be a percentage " . ($open ? 'above ' : 'from ') . $low
                    . ' and at most ' . $high . ' with at most two decimals',
                );
            }
            $fiscal[$key] = $number;
        }
        if (isset($fiscal['municipal_registration'])) {
            $registration = (string) Check::unmask($fiscal['municipal_registration']);
            if ($registration !== '' && preg_match('/^[A-Za-z0-9]{1,15}$/', $registration) !== 1) {
                throw new InvoiceError(
                    'municipal_registration takes up to 15 letters or digits',
                );
            }
            $fiscal['municipal_registration'] = $registration;
        }

        return $fiscal;
    }

    /**
     * The group without its nulls, refusing any key the API would refuse.
     *
     * @param array<string, string|null>|null $fields
     * @param list<string> $known
     * @return array<string, string>
     */
    private static function group(string $name, ?array $fields, array $known): array
    {
        if ($fields === null) {
            return [];
        }
        $unknown = array_values(array_diff(array_keys($fields), $known));
        if ($unknown !== []) {
            sort($unknown);
            throw new InvoiceError(
                "unknown {$name} keys: " . implode(', ', $unknown)
                . '. Known: ' . implode(', ', $known),
            );
        }

        return array_filter($fields, static fn (?string $value): bool => $value !== null);
    }
}
