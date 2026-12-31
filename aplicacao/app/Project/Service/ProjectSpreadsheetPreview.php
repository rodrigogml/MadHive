<?php

declare(strict_types=1);

namespace App\Project\Service;

use Generator;
use LengthException;
use OutOfBoundsException;
use UnexpectedValueException;
use XMLReader;
use ZipArchive;

/** Lê apenas valores armazenados de uma pasta de trabalho OOXML. Nunca interpreta fórmulas, estilos ou macros. */
final class ProjectSpreadsheetPreview
{
    private int $remaining = 48 * 1024 * 1024;

    private int $events = 0;

    public function __construct(private ZipArchive $zip, private int $deadline) {}

    /** Varre a aba em fluxo. Linhas e colunas esparsas conservam os endereços do arquivo sem alocar os espaços vazios. */
    public function page(int $sheet, int $offset, int $limit): array
    {
        $parts = $this->sheets();
        if (! $parts) {
            throw new UnexpectedValueException;
        }
        if (! isset($parts[$sheet])) {
            throw new OutOfBoundsException;
        }
        $sheets = array_column($parts, 'name');
        $strings = $this->strings();
        $total = $number = $bytes = 0;
        $rows = $columns = [];
        $row = null;
        $cell = null;
        foreach ($this->elements($parts[$sheet]['path'], 'worksheet') as $xml) {
            $open = $xml->nodeType === XMLReader::ELEMENT;
            $tag = $xml->localName;
            if ($tag === 'row' && $open) {
                if ($row !== null || $total >= 1048576) {
                    throw new UnexpectedValueException;
                }
                $number = (int) ($xml->getAttribute('r') ?? $number + 1);
                if ($number < 1 || $number > 1048576) {
                    throw new UnexpectedValueException;
                }
                $row = $total >= $offset && $total - $offset < $limit ? [] : null;
                $total++;
                $column = 0;
            }
            if ($row === null) {
                continue;
            }
            if ($tag === 'c' && $open) {
                if ($cell !== null) {
                    throw new UnexpectedValueException;
                }
                $address = $xml->getAttribute('r');
                if ($address !== null) {
                    if (! preg_match('/^([A-Z]{1,3})([1-9]\d{0,6})$/D', $address, $match) || (int) $match[2] !== $number) {
                        throw new UnexpectedValueException;
                    }
                    $column = 0;
                    foreach (str_split($match[1]) as $letter) {
                        $column = $column * 26 + ord($letter) - 64;
                    }
                } else {
                    $column++;
                }
                if ($column > 16384 || isset($row[$column])) {
                    throw new UnexpectedValueException;
                }
                $cell = $xml->getAttribute('t') ?? 'n';
                $value = '';
            } elseif ($open && $cell !== null && ($tag === 'v' || ($cell === 'inlineStr' && $tag === 't'))) {
                $value .= $xml->readString();
            }
            if ($open && ! $xml->isEmptyElement) {
                continue;
            }
            if ($tag === 'c' && $cell !== null) {
                if ($cell === 's' && $value !== '') {
                    $value = $strings[$value] ?? throw new UnexpectedValueException;
                }
                $bytes += strlen($value);
                $columns[$column] = true;
                if (count($columns) > 256 || $bytes > 1024 * 1024) {
                    throw new LengthException;
                }
                $row[$column] = $value;
                $cell = null;
            } elseif ($tag === 'row') {
                $rows[] = ['number' => $number, 'cells' => $row];
                $row = null;
            }
        }
        ksort($columns);
        foreach ($rows as $i => $record) {
            $rows[$i]['cells'] = array_values(array_replace(array_fill_keys(array_keys($columns), ''), $record['cells']));
        }
        $columns = array_map($this->columnName(...), array_keys($columns));

        return compact('sheets', 'sheet', 'total', 'columns', 'rows');
    }

    private function columnName(int $index): string
    {
        $name = '';
        while ($index > 0) {
            $name = chr(65 + (--$index % 26)).$name;
            $index = intdiv($index, 26);
        }

        return $name;
    }

    /** Só aceita destinos locais diretos de worksheets. Outros relacionamentos nunca são seguidos. */
    private function sheets(): array
    {
        $paths = $sheets = [];
        foreach ($this->elements('xl/_rels/workbook.xml.rels', 'Relationships') as $xml) {
            if ($xml->nodeType !== XMLReader::ELEMENT || $xml->localName !== 'Relationship') {
                continue;
            }
            $target = $xml->getAttribute('Target') ?? '';
            $id = $xml->getAttribute('Id');
            if ($id && ($xml->getAttribute('TargetMode') ?? 'Internal') === 'Internal'
                && preg_match('~^(?:/xl/)?(worksheets/[a-zA-Z0-9_.-]+\.xml)$~D', $target, $match)) {
                if (isset($paths[$id])) {
                    throw new UnexpectedValueException;
                }
                $paths[$id] = 'xl/'.$match[1];
                if (count($paths) > 256) {
                    throw new LengthException;
                }
            }
        }
        foreach ($this->elements('xl/workbook.xml', 'workbook') as $xml) {
            if ($xml->nodeType !== XMLReader::ELEMENT || $xml->localName !== 'sheet') {
                continue;
            }
            $id = $xml->getAttribute('r:id')
                ?? $xml->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships')
                ?? $xml->getAttributeNs('id', 'http://purl.oclc.org/ooxml/officeDocument/relationships');
            $name = $xml->getAttribute('name') ?? '';
            if (! isset($paths[$id]) || $name === '') {
                throw new UnexpectedValueException;
            }
            if (count($sheets) >= 256 || strlen($name) > 256) {
                throw new LengthException;
            }
            $sheets[] = ['name' => $name, 'path' => $paths[$id]];
        }

        return $sheets;
    }

    private function strings(): array
    {
        if ($this->zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }
        $strings = [];
        foreach ($this->elements('xl/sharedStrings.xml', 'sst') as $xml) {
            if ($xml->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if ($xml->localName === 'si') {
                if (count($strings) >= 100000) {
                    throw new LengthException;
                }
                $strings[] = '';
            } elseif ($xml->localName === 't' && $strings) {
                $strings[array_key_last($strings)] .= $xml->readString();
            }
        }

        return $strings;
    }

    /** Valida tamanho, CRC e declarações proibidas em blocos, inclusive quando o marcador atravessa dois blocos. */
    private function validatePart(string $path): int
    {
        $stat = $this->zip->statName($path);
        if (! $stat || ($stat['encryption_method'] ?? 0) !== 0 || ! $stat['size']
            || ! in_array($stat['comp_method'], [ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE], true)) {
            throw new UnexpectedValueException;
        }
        $length = $stat['size'];
        $limit = str_starts_with($path, 'xl/worksheets/') ? 40 : 12;
        if ($length > min($limit * 1024 * 1024, $this->remaining) || $length > max(1024 * 1024, 250 * $stat['comp_size'])) {
            throw new LengthException;
        }
        $this->remaining -= $length;
        $stream = @$this->zip->getStreamIndex($stat['index']);
        if (! $stream) {
            throw new UnexpectedValueException;
        }
        $hash = hash_init('crc32b');
        $tail = '';
        $read = 0;
        try {
            while (! feof($stream)) {
                if (hrtime(true) > $this->deadline) {
                    throw new LengthException;
                }
                $chunk = @fread($stream, 65536);
                if ($chunk === false || ($chunk === '' && ! feof($stream))) {
                    throw new UnexpectedValueException;
                }
                $read += strlen($chunk);
                $scan = $tail.$chunk;
                if ($read > $length || str_contains($chunk, "\0") || str_contains($scan, '<!DOCTYPE') || str_contains($scan, '<!ENTITY')) {
                    throw new UnexpectedValueException;
                }
                hash_update($hash, $chunk);
                $tail = substr($scan, -8);
            }
        } finally {
            fclose($stream);
        }
        if ($read !== $length || hexdec(hash_final($hash)) !== $stat['crc']) {
            throw new UnexpectedValueException;
        }

        return $stat['index'];
    }

    /** A segunda passagem interpreta o fluxo validado sem gravar XML no disco nem montar um DOM. */
    private function elements(string $path, string $root): Generator
    {
        $index = $this->validatePart($path);
        $stream = @$this->zip->getStreamIndex($index);
        if (! $stream) {
            throw new UnexpectedValueException;
        }
        $flags = LIBXML_NONET | LIBXML_COMPACT | (defined('LIBXML_NO_XXE') ? LIBXML_NO_XXE : 0);
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $xml = XMLReader::fromStream($stream, 'UTF-8', $flags);
            $found = false;
            $scalar = false;
            while ($xml->read()) {
                if ($xml->depth > 48 || ++$this->events > 4000000 || hrtime(true) > $this->deadline) {
                    throw new LengthException;
                }
                if ($xml->nodeType === XMLReader::DOC_TYPE || $xml->nodeType === XMLReader::ENTITY_REF || libxml_get_last_error()) {
                    throw new UnexpectedValueException;
                }
                if ($xml->nodeType !== XMLReader::ELEMENT && $xml->nodeType !== XMLReader::END_ELEMENT) {
                    continue;
                }
                if (! $found && $xml->localName !== $root) {
                    throw new UnexpectedValueException;
                }
                if ($scalar && $xml->nodeType === XMLReader::ELEMENT) {
                    throw new UnexpectedValueException;
                }
                $scalar = $xml->nodeType === XMLReader::ELEMENT && ! $xml->isEmptyElement
                    && in_array($xml->localName, ['v', 't', 'f'], true);
                $found = true;
                yield $xml;
            }
            if (! $found || libxml_get_last_error()) {
                throw new UnexpectedValueException;
            }
        } finally {
            if (isset($xml)) {
                $xml->close();
            }
            if (is_resource($stream)) {
                fclose($stream);
            }
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
