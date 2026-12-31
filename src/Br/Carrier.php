<?php

declare(strict_types=1);

namespace Stackin\Br;

use Stackin\Errors\InvoiceError;

/**
 * The carrier of an NF-e's transport (transp/transporta). Every field is
 * optional but at least one is required. `taxId` is a CNPJ or a CPF and is
 * left out for a carrier abroad (`state` "EX"). `stateRegistration` is 2 to
 * 14 digits or "ISENTO" and needs `state`.
 */
final class Carrier
{
    private const STATES = [
        'AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA',
        'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO', 'EX',
    ];

    public function __construct(
        public readonly ?string $taxId = null,
        public readonly ?string $name = null,
        public readonly ?string $stateRegistration = null,
        public readonly ?string $address = null,
        public readonly ?string $city = null,
        public readonly ?string $state = null,
    ) {
        if (
            $taxId === null && $name === null && $stateRegistration === null
            && $address === null && $city === null && $state === null
        ) {
            throw new InvoiceError('carrier needs at least one field');
        }

        self::checkLength($name, 'name', 2);
        self::checkLength($address, 'address', 1);
        self::checkLength($city, 'city', 1);

        if (
            $stateRegistration !== null
            && !preg_match('/^(\d{2,14}|ISENTO)$/', $stateRegistration)
        ) {
            throw new InvoiceError(
                'carrier stateRegistration must be 2 to 14 digits or ISENTO',
            );
        }

        if ($state !== null && !in_array($state, self::STATES, true)) {
            throw new InvoiceError("carrier state must be a state code or EX, got '{$state}'");
        }
    }

    private static function checkLength(?string $value, string $field, int $min): void
    {
        if ($value === null) {
            return;
        }

        $length = mb_strlen(trim($value));

        if ($length < $min || $length > 60) {
            throw new InvoiceError("carrier {$field} must be {$min} to 60 characters");
        }
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter(
            [
                'tax_id' => $this->taxId,
                'name' => $this->name,
                'state_registration' => $this->stateRegistration,
                'address' => $this->address,
                'city' => $this->city,
                'state' => $this->state,
            ],
            static fn (?string $value): bool => $value !== null,
        );
    }
}
