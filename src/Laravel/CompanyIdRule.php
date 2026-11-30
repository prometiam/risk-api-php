<?php

declare(strict_types=1);

namespace Prometiam\RiskApi\Laravel;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use LogicException;
use Prometiam\CompanyIdValidators\CompanyIdValidators;

/**
 * Laravel validation rule (Laravel 10 and later): the value is a well-formed company identifier of a country or of one identifier type.
 * It is offline arithmetic (shape and check digit), no API call and no credit; a well-formed number is not proof that a company holds it.
 *
 *     'company_id' => ['required', new CompanyIdRule('ES')],         // a country: any identifier type of that country
 *     'company_id' => ['required', new CompanyIdRule('es-nif')],     // one validator id of prometiam/company-id-validators
 *     'company_id' => ['required', new CompanyIdRule('auto')],       // guess among the European types
 *     'company_id' => ['required', CompanyIdRule::for('FR')->strict()],
 *
 * Needs `composer require prometiam/company-id-validators` (this package only suggests it, so it installs without Laravel or the validators).
 * Where a register's check digit is advisory (HR MBS, DK, SK, RO, CA, IL, TW, ...), a mismatch passes with a warning in the validators;
 * `strict()` refuses it.
 */
final class CompanyIdRule implements ValidationRule
{
    /** ISO 3166 code => the validator ids that country has. */
    public const COUNTRY_IDS = [
        'ES' => ['es-nif'], 'FR' => ['fr-siren', 'fr-siret'], 'GB' => ['gb-company'], 'IE' => ['ie-cro'],
        'PL' => ['pl-nip', 'pl-regon'], 'NO' => ['no-orgnr'], 'FI' => ['fi-ytunnus'], 'SE' => ['se-orgnr'],
        'BE' => ['be-enterprise'], 'HR' => ['hr-oib', 'hr-mbs'], 'DK' => ['dk-cvr'], 'EE' => ['ee-registry-code'],
        'SK' => ['sk-ico'], 'CH' => ['ch-uid'], 'LV' => ['lv-regcode'], 'CY' => ['cy-number'], 'CZ' => ['cz-ico'],
        'RO' => ['ro-cui'], 'LT' => ['lt-code'], 'CA' => ['ca-corporation'], 'AU' => ['au-acn', 'au-abn'],
        'IL' => ['il-company'], 'SG' => ['sg-uen'], 'JP' => ['jp-corporate-number'], 'TW' => ['tw-ubn'],
        'CO' => ['co-nit'], 'BR' => ['br-cnpj'], 'AR' => ['ar-cuit'], 'UA' => ['ua-edrpou'], 'RS' => ['rs-mb'],
        'EC' => ['ec-ruc'], 'CL' => ['cl-rut'], 'NL' => ['nl-kvk'], 'US' => ['us-number'], 'DE' => ['de-lei'],
        'MX' => ['mx-lei'],
    ];

    /** @var list<string> */
    private readonly array $ids;
    private bool $strict = false;

    /** @param string $target a two-letter country code (ES, FR, GB, ...), a validator id (es-nif, fr-siren, ...) or 'auto' */
    public function __construct(private readonly string $target = 'auto')
    {
        if (preg_match('/^[A-Za-z]{2}$/', $target) === 1) {
            $cc = strtoupper($target);
            if (!isset(self::COUNTRY_IDS[$cc])) {
                throw new \InvalidArgumentException("CompanyIdRule: no company identifier validator for country {$cc}. Use a validator id or 'auto'.");
            }
            $this->ids = self::COUNTRY_IDS[$cc];
        } else {
            $this->ids = [$target]; // an unknown id throws from the validators when the rule runs
        }
    }

    public static function for(string $target): self
    {
        return new self($target);
    }

    /** Refuse a number whose advisory check digit does not match (it is accepted with a warning by default). */
    public function strict(bool $strict = true): self
    {
        $this->strict = $strict;
        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!class_exists(CompanyIdValidators::class)) {
            throw new LogicException('CompanyIdRule needs prometiam/company-id-validators: composer require prometiam/company-id-validators');
        }
        if (!is_string($value) && !is_int($value)) {
            $fail("The {$attribute} must be a company identifier.");
            return;
        }
        $first = null;
        foreach ($this->ids as $id) {
            $r = CompanyIdValidators::validate($id, (string) $value);
            if ($r['ok'] && !($this->strict && ($r['checkDigit'] ?? null) === 'advisory_bad')) {
                return;
            }
            $first ??= $r;
        }
        $fail($first['reason'] ?? ($first['note'] ?? "The {$attribute} is not a valid company identifier."));
    }
}
