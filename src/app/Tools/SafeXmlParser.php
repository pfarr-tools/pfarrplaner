<?php

namespace App\Tools;

use DOMDocument;
use SimpleXMLElement;
use UnexpectedValueException;

/** Parse XML without resolving external entities or accessing remote resources. */
final class SafeXmlParser
{
    /** Parse XML while refusing DTD declarations and external network access. */
    public static function loadString(string $xml): DOMDocument
    {
        $document = new DOMDocument;
        $document->resolveExternals = false;
        $document->substituteEntities = false;
        $document->validateOnParse = false;
        $previousErrorMode = libxml_use_internal_errors(true);

        try {
            if (! $document->loadXML($xml, LIBXML_NONET) || $document->doctype !== null) {
                throw new UnexpectedValueException('The XML document is invalid or declares a DTD.');
            }

            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
    }

    /** Parse XML into SimpleXML with the same protections as DOM parsing. */
    public static function loadSimpleXmlString(string $xml): SimpleXMLElement
    {
        $simpleXml = simplexml_import_dom(self::loadString($xml));
        if (! $simpleXml instanceof SimpleXMLElement) {
            throw new UnexpectedValueException('The XML document could not be converted to SimpleXML.');
        }

        return $simpleXml;
    }
}
