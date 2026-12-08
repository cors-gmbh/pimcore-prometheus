<?php

declare(strict_types=1);

/*
 * CORS GmbH
 *
 * This source file is available under the MIT license
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) CORS GmbH (https://www.cors.gmbh)
 * @license    https://opensource.org/license/mit MIT
 *
 */

namespace CORS\Bundle\PrometheusBundle\Behat\Service;

/**
 * A response of the metrics endpoint, parsed and validated against the Prometheus text exposition format 0.0.4
 * (https://prometheus.io/docs/instrumenting/exposition_formats/). parse() throws on the first line a scraper would
 * reject or misread: unknown line shapes, invalid metric or label names, escape sequences the format does not know,
 * values that are no numbers, a TYPE after the samples of its family, families split up or declared twice, and
 * samples that repeat a label set.
 */
final class Exposition
{
    private const string METRIC_NAME = '[a-zA-Z_:][a-zA-Z0-9_:]*';

    private const string LABEL_NAME = '[a-zA-Z_][a-zA-Z0-9_]*';

    private const array TYPES = ['counter', 'gauge', 'histogram', 'summary', 'untyped'];

    private const array SUFFIXES = [
        'histogram' => ['_bucket', '_sum', '_count'],
        'summary' => ['', '_sum', '_count'],
    ];

    /**
     * @param array<string, array{help: ?string, type: ?string, samples: list<array{name: string, labels: array<string, string>, value: string}>}> $families
     * @param list<string> $lines
     */
    private function __construct(
        private array $families,
        private array $lines,
    ) {
    }

    public static function parse(string $content): self
    {
        if ('' === $content || !str_ends_with($content, "\n")) {
            throw new \UnexpectedValueException('The exposition has to end with a line feed.');
        }

        $lines = explode("\n", substr($content, 0, -1));
        $families = [];
        $current = null;
        $closed = [];
        $seen = [];

        foreach ($lines as $index => $line) {
            $number = $index + 1;

            try {
                if ('' === trim($line)) {
                    continue;
                }

                if (preg_match('/^#\s*(HELP|TYPE)\s+(' . self::METRIC_NAME . ')(?:\s+(.*))?$/', $line, $match)) {
                    [, $keyword, $name] = $match;
                    $argument = $match[3] ?? '';

                    if (isset($closed[$name]) || (null !== $current && $current !== $name && isset($families[$name]))) {
                        throw new \UnexpectedValueException(sprintf('the family "%s" appears in more than one place', $name));
                    }

                    $families[$name] ??= ['help' => null, 'type' => null, 'samples' => []];

                    if (null !== $current && $current !== $name) {
                        $closed[$current] = true;
                    }
                    $current = $name;

                    if ('HELP' === $keyword) {
                        if (null !== $families[$name]['help']) {
                            throw new \UnexpectedValueException(sprintf('a second HELP for "%s"', $name));
                        }

                        $families[$name]['help'] = self::unescape($argument, false);

                        continue;
                    }

                    if (null !== $families[$name]['type']) {
                        throw new \UnexpectedValueException(sprintf('a second TYPE for "%s"', $name));
                    }

                    if ([] !== $families[$name]['samples']) {
                        throw new \UnexpectedValueException(sprintf('the TYPE of "%s" follows its samples', $name));
                    }

                    if (!\in_array($argument, self::TYPES, true)) {
                        throw new \UnexpectedValueException(sprintf('unknown type "%s"', $argument));
                    }

                    $families[$name]['type'] = $argument;

                    continue;
                }

                if (str_starts_with($line, '#')) {
                    // any other comment
                    continue;
                }

                [$sampleName, $labels, $value] = self::parseSample($line);
                $family = self::familyOf($sampleName, $families);

                if (null !== $current && $current !== $family) {
                    $closed[$current] = true;
                }

                if (isset($closed[$family])) {
                    throw new \UnexpectedValueException(sprintf('the family "%s" appears in more than one place', $family));
                }

                $current = $family;
                $families[$family] ??= ['help' => null, 'type' => null, 'samples' => []];

                $key = $sampleName . json_encode(self::sorted($labels));

                if (isset($seen[$key])) {
                    throw new \UnexpectedValueException(sprintf('the sample %s appears twice', $key));
                }

                $seen[$key] = true;
                $families[$family]['samples'][] = ['name' => $sampleName, 'labels' => $labels, 'value' => $value];
            } catch (\UnexpectedValueException $exception) {
                throw new \UnexpectedValueException(
                    sprintf('Line %d is not valid Prometheus text format, %s: %s', $number, $exception->getMessage(), $line),
                    0,
                    $exception,
                );
            }
        }

        return new self($families, $lines);
    }

    /**
     * @return list<string>
     */
    public function getFamilyNames(): array
    {
        return array_keys($this->families);
    }

    public function hasFamily(string $name): bool
    {
        return isset($this->families[$name]);
    }

    /**
     * @return array{help: ?string, type: ?string, samples: list<array{name: string, labels: array<string, string>, value: string}>}
     */
    public function getFamily(string $name): array
    {
        if (!isset($this->families[$name])) {
            throw new \RuntimeException(sprintf(
                'The metric "%s" is not exposed. Exposed: %s',
                $name,
                implode(', ', $this->getFamilyNames()),
            ));
        }

        return $this->families[$name];
    }

    public function hasLine(string $line): bool
    {
        return \in_array($line, $this->lines, true);
    }

    /**
     * @return list<string>
     */
    public function getLines(): array
    {
        return $this->lines;
    }

    /**
     * @return array{0: string, 1: array<string, string>, 2: string}
     */
    private static function parseSample(string $line): array
    {
        if (!preg_match('/^(' . self::METRIC_NAME . ')/', $line, $match)) {
            throw new \UnexpectedValueException('no metric name');
        }

        $name = $match[1];
        $rest = substr($line, \strlen($name));
        $labels = [];

        if (str_starts_with($rest, '{')) {
            $rest = substr($rest, 1);

            while (!str_starts_with($rest, '}')) {
                if (!preg_match('/^(' . self::LABEL_NAME . ')="((?:[^"\\\\]|\\\\.)*)"(,?)/', $rest, $label)) {
                    throw new \UnexpectedValueException('a label is malformed');
                }

                if (isset($labels[$label[1]])) {
                    throw new \UnexpectedValueException(sprintf('the label "%s" appears twice', $label[1]));
                }

                $labels[$label[1]] = self::unescape($label[2], true);
                $rest = substr($rest, \strlen($label[0]));

                if ('' === $label[3] && !str_starts_with($rest, '}')) {
                    throw new \UnexpectedValueException('labels have to be separated by commas');
                }
            }

            $rest = substr($rest, 1);
        }

        if (!preg_match('/^ +(\S+)(?: +(-?\d+))?$/', $rest, $parts)) {
            throw new \UnexpectedValueException('the value is missing or followed by something else than a timestamp');
        }

        $value = $parts[1];

        if (!\in_array($value, ['NaN', '+Inf', '-Inf'], true) && !is_numeric($value)) {
            throw new \UnexpectedValueException(sprintf('"%s" is no number', $value));
        }

        return [$name, $labels, $value];
    }

    /**
     * The format knows \\ and \n in HELP texts and label values, and \" in label values only.
     */
    private static function unescape(string $text, bool $isLabelValue): string
    {
        $allowed = $isLabelValue ? ['\\\\' => '\\', '\n' => "\n", '\"' => '"'] : ['\\\\' => '\\', '\n' => "\n"];

        return (string) preg_replace_callback('/\\\\(.?)/s', static function (array $match) use ($allowed): string {
            if (!isset($allowed[$match[0]])) {
                throw new \UnexpectedValueException(sprintf('the escape sequence "%s" is not defined', $match[0]));
            }

            return $allowed[$match[0]];
        }, $text);
    }

    /**
     * @param array<string, array{help: ?string, type: ?string, samples: list<array{name: string, labels: array<string, string>, value: string}>}> $families
     */
    private static function familyOf(string $sampleName, array $families): string
    {
        foreach (self::SUFFIXES as $type => $suffixes) {
            foreach ($suffixes as $suffix) {
                if ('' === $suffix || !str_ends_with($sampleName, $suffix)) {
                    continue;
                }

                $family = substr($sampleName, 0, -\strlen($suffix));

                if (($families[$family]['type'] ?? null) === $type) {
                    return $family;
                }
            }
        }

        return $sampleName;
    }

    /**
     * @param array<string, string> $labels
     *
     * @return array<string, string>
     */
    private static function sorted(array $labels): array
    {
        ksort($labels);

        return $labels;
    }
}
