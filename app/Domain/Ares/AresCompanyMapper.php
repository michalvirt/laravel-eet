<?php

declare(strict_types=1);

namespace App\Domain\Ares;

use App\Domain\Identity\LegalForm;

final class AresCompanyMapper
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function map(array $payload): AresLookupResult
    {
        $form = (string) ($payload['pravniForma'] ?? $payload['pravniFormaRos'] ?? '');
        $naturalPerson = LegalForm::isNaturalPerson($form);

        if ($form === '' || $form === '000') {
            return new AresLookupResult('incomplete');
        }

        $registrations = is_array($payload['seznamRegistraci'] ?? null) ? $payload['seznamRegistraci'] : [];
        if (! empty($payload['datumZaniku']) || ($registrations['stavZdrojeRos'] ?? null) === 'ZANIKLY') {
            return new AresLookupResult('ended');
        }

        $seat = is_array($payload['sidlo'] ?? null) ? $payload['sidlo'] : [];
        $warnings = [];
        if (($seat['kodStatu'] ?? 'CZ') !== 'CZ') {
            $warnings[] = 'Sídlo mimo ČR, zkontrolujte adresu ručně.';
        }

        $dic = isset($payload['dic']) ? $this->clean((string) $payload['dic']) : null;
        if ($dic !== null && ! preg_match('/^CZ[0-9]{8,10}$/', $dic)) {
            $warnings[] = 'DIČ z ARES má nečekaný tvar a nebylo převzato.';
            $dic = null;
        } elseif ($naturalPerson && $dic !== null && preg_match('/^CZ[0-9]{9,10}$/', $dic)) {
            $warnings[] = 'Jde o fyzickou osobu. DIČ obvykle obsahuje rodné číslo, zkontrolujte ho.';
        } elseif (! $naturalPerson && $dic !== null && preg_match('/^CZ[0-9]{9,10}$/', $dic)) {
            $warnings[] = 'DIČ má 9–10 číslic. U právnické osoby ho zkontrolujte.';
        }

        if ($naturalPerson) {
            $warnings[] = 'Načtena podnikající fyzická osoba.';
        }

        $streetName = $this->clean((string) ($seat['nazevUlice'] ?? $seat['nazevCastiObce'] ?? ''));
        $street = trim($streetName.' '.$this->houseNumber($seat));
        $city = $this->city($seat);
        $zip = str_pad((string) ($seat['psc'] ?? ''), 5, '0', STR_PAD_LEFT);

        $vatActive = $dic !== null && ($registrations['stavZdrojeDph'] ?? null) === 'AKTIVNI';

        return new AresLookupResult('found', [
            'name' => $this->limit($this->clean((string) ($payload['obchodniJmeno'] ?? '')), 255),
            'ico' => $this->clean((string) ($payload['ico'] ?? '')),
            'street' => $this->limit($street, 255),
            'city' => $this->limit($city, 255),
            'zip' => preg_match('/^\d{5}$/', $zip) ? $zip : '',
            'legal_form_code' => $form,
            'is_natural_person' => $naturalPerson,
            'dic' => $dic,
            'eet_eic' => self::suggestEic($naturalPerson, $this->clean((string) ($payload['ico'] ?? '')), $dic),
            'is_vat_payer' => $vatActive,
            'ares_record_updated_at' => $payload['datumAktualizace'] ?? null,
        ], $warnings);
    }

    private static function suggestEic(bool $naturalPerson, string $ico, ?string $dic): ?string
    {
        if ($naturalPerson && $dic !== null && preg_match('/^CZ[0-9]{9,10}$/', $dic)) {
            return $dic;
        }

        $digits = preg_replace('/\D/', '', $ico) ?? '';
        if (! $naturalPerson && preg_match('/^\d{8}$/', $digits)) {
            return 'CZ'.$digits;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $seat
     */
    private function houseNumber(array $seat): string
    {
        $number = (string) ($seat['cisloDomovni'] ?? '');
        $orientation = (string) ($seat['cisloOrientacni'] ?? '');
        $letter = (string) ($seat['cisloOrientacniPismeno'] ?? '');
        if ($orientation !== '') {
            $number .= '/'.$orientation.$letter;
        }

        return trim($number);
    }

    /**
     * @param  array<string, mixed>  $seat
     */
    private function city(array $seat): string
    {
        $text = (string) ($seat['textovaAdresa'] ?? '');
        if (preg_match('/\b\d{3}\s?\d{2}\s+(.+)$/u', $text, $match)) {
            return $this->clean($match[1]);
        }

        return $this->clean((string) ($seat['nazevObce'] ?? ''));
    }

    private function clean(string $value): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?? '';
        $value = preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $value) ?? '';

        return trim($value);
    }

    private function limit(string $value, int $max): string
    {
        return mb_substr($value, 0, $max);
    }
}
