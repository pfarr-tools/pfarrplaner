<?php

namespace Tests\Unit;

use App\Tools\SafeXmlParser;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/** Verify the application rejects DTDs without breaking ordinary XML inputs. */
final class SafeXmlParserUnitTest extends TestCase
{
    /** Regular XML remains available to document importers. */
    public function test_loads_xml_without_a_doctype(): void
    {
        $document = SafeXmlParser::loadString('<?xml version="1.0"?><root><title>Grüße</title></root>');

        self::assertSame('Grüße', $document->getElementsByTagName('title')->item(0)?->textContent);
    }

    /** XML with an external file entity is rejected before use by application code. */
    public function test_rejects_doctype_with_external_entity(): void
    {
        $xml = '<!DOCTYPE root [<!ENTITY secret SYSTEM "file:///etc/passwd">]><root>&secret;</root>';

        $this->expectException(UnexpectedValueException::class);

        SafeXmlParser::loadString($xml);
    }

    /** SimpleXML callers use the same rejecting parser. */
    public function test_simple_xml_loader_rejects_doctype(): void
    {
        $this->expectException(UnexpectedValueException::class);

        SafeXmlParser::loadSimpleXmlString('<!DOCTYPE root><root/>');
    }
}
