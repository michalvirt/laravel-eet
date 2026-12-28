<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Eet\EetResponseReader;
use App\Domain\Eet\EetTransportResult;
use Tests\Support\SignsEetResponses;
use Tests\TestCase;

class EetResponseReaderTest extends TestCase
{
    use SignsEetResponses;

    private const UUID = '123e4567-e89b-42d3-a456-426655440000';

    protected function setUp(): void
    {
        parent::setUp();
        $this->trustTestAuthority();
    }

    public function test_signed_confirmation_is_trusted_and_parsed(): void
    {
        $result = $this->read($this->confirmationXml(self::UUID));

        $this->assertSame('confirmed', $result->outcome);
        $this->assertNull($result->message);
        $this->assertTrue($result->signatureValid);
        $this->assertTrue($result->testFlag);
        $this->assertSame(self::POK, $result->pok);
        $this->assertSame('2027-01-02T10:00:00+01:00', $result->serverTime);
        $this->assertSame([['code' => '1', 'message' => 'EIC poplatnika se neshoduje']], $result->warnings);
    }

    public function test_changed_content_is_not_trusted(): void
    {
        $xml = str_replace('4c7a53cf9125', '4c7a53cf9999', $this->confirmationXml(self::UUID));

        $result = $this->read($xml);

        $this->assertFalse($result->signatureValid);
        $this->assertSame('Obsah odpovědi neodpovídá podpisu.', $result->message);
    }

    /**
     * A reply recorded from the EET playground on 27 December 2026, checked
     * against the bundled I.CA certificates as of that day.
     */
    public function test_recorded_playground_reply_passes_with_the_bundled_authority(): void
    {
        config(['eet.response_ca_bundle' => resource_path('eet/response-ca.pem')]);
        $this->travelTo('2026-12-27 22:00:00');
        $xml = (string) file_get_contents(base_path('tests/Fixtures/eet/playground-confirmation.xml'));
        preg_match('/uuid_zpravy="([^"]+)"/', $xml, $uuid);

        $result = app(EetResponseReader::class)->read($xml, $uuid[1], 200, 10);

        $this->assertSame('confirmed', $result->outcome);
        $this->assertTrue($result->signatureValid, (string) $result->message);
        $this->assertStringEndsWith('-ff', (string) $result->pok);
    }

    public function test_signature_over_another_body_is_not_trusted(): void
    {
        $signed = $this->confirmationXml(self::UUID);
        preg_match('~<soap:Body.*</soap:Body>~s', $signed, $body);
        $forged = str_replace(['wsu:Id="Body"', '4c7a53cf9125'], ['wsu:Id="Other"', '4c7a53cf9999'], $body[0]);
        $moved = str_replace($body[0], $forged, $signed);
        $moved = str_replace('</soap:Header>', '<x:Wrap xmlns:x="urn:x">'.str_replace('soap:Body', 'x:Kept', $body[0]).'</x:Wrap></soap:Header>', $moved);

        $result = $this->read($moved);

        $this->assertFalse($result->signatureValid);
        $this->assertSame('Podpis odpovědi se nevztahuje na její tělo.', $result->message);
    }

    public function test_signer_outside_the_configured_authority_is_rejected(): void
    {
        $xml = $this->confirmationXml(self::UUID);
        $this->trustTestAuthority();

        $result = $this->read($xml);

        $this->assertFalse($result->signatureValid);
        $this->assertSame('Certifikát podpisu nevydala důvěryhodná autorita.', $result->message);
    }

    public function test_certificate_of_someone_else_is_rejected(): void
    {
        $this->trustTestAuthority('Jiny subjekt');

        $result = $this->read($this->confirmationXml(self::UUID));

        $this->assertFalse($result->signatureValid);
        $this->assertSame('Odpověď nepodepsal správce daně.', $result->message);
    }

    public function test_nothing_is_trusted_without_a_configured_authority(): void
    {
        $xml = $this->confirmationXml(self::UUID);
        config(['eet.response_ca_bundle' => null]);

        $result = $this->read($xml);

        $this->assertFalse($result->signatureValid);
        $this->assertStringContainsString('EET_RESPONSE_CA_BUNDLE', (string) $result->message);
    }

    public function test_answer_to_another_message_is_refused(): void
    {
        $result = $this->read($this->confirmationXml('00000000-0000-4000-8000-000000000000'));

        $this->assertSame('invalid_response', $result->outcome);
        $this->assertNull($result->pok);
    }

    public function test_unsigned_error_and_verification_answers_are_read(): void
    {
        $error = $this->read($this->errorXml(self::UUID, '4'));
        $verified = $this->read($this->errorXml(self::UUID, '0'));

        $this->assertSame(['error', '4', false], [$error->outcome, $error->errorCode, $error->signatureValid]);
        $this->assertSame('verification_ok', $verified->outcome);
    }

    public function test_rubbish_and_document_types_are_refused(): void
    {
        $this->assertSame('invalid_response', $this->read('<html>503</html>')->outcome);
        $this->assertSame('invalid_response', $this->read('')->outcome);
        $this->assertSame('invalid_response', $this->read('<!DOCTYPE a [<!ENTITY e "x">]><a>&e;</a>')->outcome);
    }

    private function read(string $xml): EetTransportResult
    {
        return app(EetResponseReader::class)->read($xml, self::UUID, 200, 10);
    }
}
