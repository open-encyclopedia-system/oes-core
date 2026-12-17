<?php

namespace OES\Rest;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (!class_exists(__NAMESPACE__ . '\Turtle_Writer', false)) {

    /**
     * Minimal, dependency-free writer for RDF 1.1 Turtle.
     *
     * It takes JSON-LD-shaped PHP arrays (nodes with '@id', '@type' and property => value pairs), flattens them
     * into a small in-memory graph (subject => predicate => objects) and serializes that graph as Turtle.
     *
     * Rules applied while building the graph:
     *  - Nodes with an '@id' become IRI subjects. The same IRI described in several places is merged.
     *  - Nodes without an '@id' become blank nodes, written inline as [ ... ].
     *  - A list of values becomes several objects for the same predicate.
     *  - Strings become IRIs, typed literals (xsd:date, ...) or language-tagged literals depending on the property.
     *  - Keys starting with '@' (e.g. '@context') are ignored; keys without a prefix live in the schema: namespace.
     */
    class Turtle_Writer
    {
        /** Properties whose string values are IRIs (when they look like one). */
        private const IRI_PROPERTIES = ['url', 'sameAs', 'license', 'image', 'contentUrl', 'thumbnailUrl'];

        /** Properties whose string values are dates. */
        private const DATE_PROPERTIES = ['datePublished', 'dateModified', 'dateCreated', 'startDate', 'endDate'];

        /** Properties containing natural-language text, tagged with the node's inLanguage. */
        private const TEXT_PROPERTIES = ['headline', 'alternativeHeadline', 'name', 'description', 'abstract', 'text'];

        /** Properties whose string values are integers. */
        private const INTEGER_PROPERTIES = ['position'];

        /** @var array<string, string> prefix => namespace IRI */
        private array $prefixes;

        /** @var string Base used to resolve relative IRIs such as "/?p=1" */
        private string $base;

        /** @var string IRI of the described document, used to resolve "#fragment" IRIs */
        private string $document;

        /** @var array<string, array<string, array<string, bool>>> subject => predicate => [object term => true] */
        private array $graph = [];

        /** @var array<string, int> blank node label => number of times it is used as an object */
        private array $references = [];

        private int $blankNodes = 0;

        public function __construct(array $prefixes, string $base = '', string $document = '')
        {
            $this->prefixes = array_merge(['xsd' => 'http://www.w3.org/2001/XMLSchema#'], $prefixes);
            $this->base = $base;
            $this->document = $document;
        }

        /**
         * Adds a node (and everything nested in it) to the graph.
         *
         * @return string|null The subject term (<iri> or _:label), or null if the node is empty.
         */
        public function add_node(array $node): ?string
        {
            $id = $node['@id'] ?? null;
            $subject = (is_string($id) && $id !== '') ? $this->iri($id) : '_:b' . (++$this->blankNodes);

            // Reserve the subject first so parents are written before the nodes nested in them.
            $this->graph[$subject] = $this->graph[$subject] ?? [];

            foreach ($this->as_list($node['@type'] ?? []) as $type) {
                if ($term = $this->type_term($type)) {
                    $this->add($subject, 'a', $term);
                }
            }

            $language = $this->language_tag($node['inLanguage'] ?? null);

            foreach ($node as $key => $value) {
                $key = (string)$key;
                if ($key === '' || $key[0] === '@') {
                    continue;
                }

                $split = $this->split_key($key);
                if (!$split) {
                    continue;
                }

                [$predicate, $local] = $split;
                foreach ($this->as_list($value) as $item) {
                    $term = $this->term($local, $item, $language);
                    if ($term !== null) {
                        $this->add($subject, $predicate, $term);
                    }
                }
            }

            if (empty($this->graph[$subject])) {
                unset($this->graph[$subject]);
                return str_starts_with($subject, '_:') ? null : $subject;
            }

            return $subject;
        }

        /**
         * Serializes the graph as Turtle.
         */
        public function serialize(): string
        {
            $out = '';
            foreach ($this->prefixes as $prefix => $namespace) {
                $out .= '@prefix ' . $prefix . ': ' . $this->escape_iri($namespace) . " .\n";
            }
            $out .= "\n";

            foreach ($this->graph as $subject => $predicates) {
                if (!$predicates || $this->is_inlined((string)$subject)) {
                    continue;
                }
                $out .= $subject . "\n" . $this->predicate_list($predicates, 1) . " .\n\n";
            }

            return rtrim($out) . "\n";
        }

        /**
         * Builds an <iri> term. Relative references are resolved against the base (or the document for fragments).
         */
        public function iri(string $value): string
        {
            $value = trim($value);

            if (!preg_match('/^[A-Za-z][A-Za-z0-9+.\-]*:/', $value)) {
                if ($value !== '' && $value[0] === '#') {
                    $value = $this->document . $value;
                } else {
                    $value = rtrim($this->base, '/') . '/' . ltrim($value, '/');
                }
            }

            return $this->escape_iri($value);
        }

        // ----------------------------------------------------------------------------------------------------
        // Graph building
        // ----------------------------------------------------------------------------------------------------

        private function add(string $subject, string $predicate, string $object): void
        {
            if (isset($this->graph[$subject][$predicate][$object])) {
                return;
            }

            $this->graph[$subject][$predicate][$object] = true;

            if (str_starts_with($object, '_:')) {
                $this->references[$object] = ($this->references[$object] ?? 0) + 1;
            }
        }

        /**
         * Normalizes a value to a flat list of items. Associative arrays are nodes and count as a single item.
         */
        private function as_list(mixed $value): array
        {
            if (!is_array($value)) {
                return $value === null ? [] : [$value];
            }

            if ($value === []) {
                return [];
            }

            if (array_keys($value) !== range(0, count($value) - 1)) {
                return [$value];
            }

            $items = [];
            foreach ($value as $entry) {
                foreach ($this->as_list($entry) as $item) {
                    $items[] = $item;
                }
            }
            return $items;
        }

        /**
         * Converts one value into an object term, or null if it can't or shouldn't be written.
         *
         * @param string      $local    Local property name when the property lives in schema:, otherwise ''.
         */
        private function term(string $local, mixed $value, ?string $language): ?string
        {
            if (is_bool($value)) {
                return $value ? 'true' : 'false';
            }

            if (is_int($value)) {
                return (string)$value;
            }

            if (is_float($value)) {
                return is_finite($value) ? '"' . $value . '"^^xsd:double' : null;
            }

            if (is_array($value)) {
                return $this->add_node($value);
            }

            if (!is_string($value)) {
                return null;
            }

            $value = trim($value);
            if ($value === '') {
                return null;
            }

            if (in_array($local, self::IRI_PROPERTIES, true) && preg_match('#^(https?://|mailto:|/)#i', $value)) {
                return $this->iri($value);
            }

            if (in_array($local, self::DATE_PROPERTIES, true) && ($datatype = $this->date_datatype($value))) {
                return $this->literal($value) . '^^' . $datatype;
            }

            if (in_array($local, self::INTEGER_PROPERTIES, true) && ctype_digit($value)) {
                return $value;
            }

            $literal = $this->literal($value);

            if ($language && in_array($local, self::TEXT_PROPERTIES, true)) {
                return $literal . '@' . $language;
            }

            return $literal;
        }

        private function date_datatype(string $value): ?string
        {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return 'xsd:date';
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+\-]\d{2}:\d{2})?$/', $value)) {
                return 'xsd:dateTime';
            }
            if (preg_match('/^\d{4}-\d{2}$/', $value)) {
                return 'xsd:gYearMonth';
            }
            if (preg_match('/^\d{4}$/', $value)) {
                return 'xsd:gYear';
            }
            return null;
        }

        private function type_term(mixed $type): ?string
        {
            if (!is_string($type) || $type === '') {
                return null;
            }

            if (preg_match('#^[a-z][a-z0-9+.\-]*://#i', $type)) {
                return $this->iri($type);
            }

            $split = $this->split_key($type);
            return $split ? $split[0] : null;
        }

        /**
         * Resolves a key such as "headline" or "oes:status" to a prefixed name.
         *
         * @return array{0: string, 1: string}|null [prefixed name, local name if in schema: otherwise ''], or null
         *                                         if the key can't be expressed as a prefixed name.
         */
        private function split_key(string $key): ?array
        {
            if (str_contains($key, ':')) {
                [$prefix, $local] = explode(':', $key, 2);
            } else {
                $prefix = 'schema';
                $local = $key;
            }

            if (!isset($this->prefixes[$prefix]) || !preg_match('/^[A-Za-z_][A-Za-z0-9_\-]*$/', $local)) {
                return null;
            }

            return [$prefix . ':' . $local, $prefix === 'schema' ? $local : ''];
        }

        private function language_tag(mixed $value): ?string
        {
            if (!is_string($value)) {
                return null;
            }

            $value = str_replace('_', '-', trim($value));
            return preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $value) ? $value : null;
        }

        // ----------------------------------------------------------------------------------------------------
        // Serialization
        // ----------------------------------------------------------------------------------------------------

        private function is_inlined(string $subject): bool
        {
            return str_starts_with($subject, '_:') && ($this->references[$subject] ?? 0) === 1;
        }

        private function predicate_list(array $predicates, int $depth): string
        {
            $indent = str_repeat('    ', $depth);
            $lines = [];

            foreach ($predicates as $predicate => $objects) {
                $rendered = [];
                foreach (array_keys($objects) as $index => $object) {
                    // Objects after the first one sit on a continuation line, one level deeper.
                    $rendered[] = $this->render_object((string)$object, $depth + ($index > 0 ? 1 : 0));
                }
                $lines[] = $indent . $predicate . ' ' . implode(",\n" . $indent . '    ', $rendered);
            }

            return implode(" ;\n", $lines);
        }

        private function render_object(string $term, int $depth): string
        {
            if ($this->is_inlined($term) && !empty($this->graph[$term])) {
                return "[\n" . $this->predicate_list($this->graph[$term], $depth + 1) . "\n" . str_repeat('    ', $depth) . ']';
            }

            return $term;
        }

        private function literal(string $value): string
        {
            if (function_exists('wp_check_invalid_utf8')) {
                $value = wp_check_invalid_utf8($value, true);
            }

            $value = strtr($value, [
                '\\' => '\\\\',
                '"' => '\\"',
                "\n" => '\\n',
                "\r" => '\\r',
                "\t" => '\\t',
                "\x08" => '\\b',
                "\x0C" => '\\f',
            ]);

            $value = preg_replace_callback(
                '/[\x00-\x1F\x7F]/',
                fn($match) => sprintf('\\u%04X', ord($match[0])),
                $value
            );

            return '"' . $value . '"';
        }

        private function escape_iri(string $value): string
        {
            $value = preg_replace_callback(
                '/[\x00-\x20<>"{}|^`\\\\]/',
                fn($match) => rawurlencode($match[0]),
                $value
            );

            return '<' . $value . '>';
        }
    }
}
