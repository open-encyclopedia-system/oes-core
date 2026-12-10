<?php

namespace OES\Rest;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (!class_exists(__NAMESPACE__ . '\Post_JSON_CSL', false) && class_exists(__NAMESPACE__ . '\Post', false)) {

    /**
     * Exports a post as one CSL-JSON item (https://citeproc-js.readthedocs.io/en/latest/csl-json/markup.html),
     * ready for CSL processors (citeproc-js, citeproc-php, Pandoc, Zotero import).
     */
    class Post_JSON_CSL extends \OES\Rest\Post
    {
        /** schema.org type => CSL type. */
        const TYPE_MAP = [
            'ScholarlyArticle' => 'article-journal',
            'MedicalScholarlyArticle' => 'article-journal',
            'Article' => 'article',
            'TechArticle' => 'article',
            'NewsArticle' => 'article-newspaper',
            'BlogPosting' => 'post-weblog',
            'Chapter' => 'chapter',
            'Book' => 'book',
            'Thesis' => 'thesis',
            'Report' => 'report',
            'Dataset' => 'dataset',
            'WebPage' => 'webpage',
            'CreativeWork' => 'document',
        ];

        public function get_data(): array
        {
            $url = $this->data['url'] ?? null;
            $type = $this->map_csl_type();
            $issued = $this->map_date($this->data['pub_date'] ?? null);
            $volume = $this->data['volume'] ?? null;
            $issue = $this->data['issue'] ?? null;
            $page = $this->data['pages'] ?? null;

            $item = [
                'id' => 'oes-' . ($this->post->ID ?? md5((string)$url)),
                'type' => $type,
                'title' => $this->data['title'] ?? ($this->data['name'] ?? null),
                'author' => $this->map_names($this->data['authors'] ?? null),
                'editor' => $this->map_names($this->data['editors'] ?? null),
                'translator' => $this->map_names($this->data['translators'] ?? null),
                'issued' => $issued,
                'container-title' => $this->data['container'] ?? $this->get_container_title(), //todo container does not yet exisits, could be collection or else
                'volume' => $volume,
                'issue' => $issue,
                'page' => $page,
                'publisher' => $this->map_publisher_name($this->data['publisher'] ?? null),
                'DOI' => $this->map_doi($this->data['doi'] ?? null),
                'URL' => $url,
                'language' => $this->data['language'] ?? null,
                'version' => $this->data['version_field'] ?? null,
                'abstract' => isset($this->data['excerpt']) ? trim(wp_strip_all_tags((string)$this->data['excerpt'])) : null,
            ];

            // Journal articles without volume/issue/pages: stops Chicago 18 from printing "ahead of print".
            if ($type === 'article-journal' && $issued && !$volume && !$issue && !$page) {
                $item['available-date'] = $issued;
            }

            $item = oes_remove_empty_from_array($item);

            return apply_filters('oes/rest/csl_json_item', $item, $this->data);
        }

        protected function map_csl_type(): string
        {
            $schema = $this->data['schema'] ?? '';
            $schema = is_array($schema) ? (string)reset($schema) : (string)$schema;
            $schema = preg_replace('#^(?:https?://schema\.org/|schema:)#i', '', $schema);

            return apply_filters('oes/rest/csl_json_type', self::TYPE_MAP[$schema] ?? 'document', $schema, $this->data);
        }

        protected function get_container_title(): ?string
        {
            // todo Journal-like container: the site, unless the post data brings its own.
            return oes_get_publication_title(); //function_exists('get_bloginfo') ? (get_bloginfo('name') ?: null) : null;
        }

        /**
         * Accepts a string, one person/organisation array, or a list of them.
         * Recognised keys: family/given, familyName/givenName, last_name/first_name, name, literal.
         */
        protected function map_names($value): array
        {
            if (empty($value)) {
                return [];
            }
            if (is_string($value) || (is_array($value) && !array_is_list($value))) {
                $value = [$value];
            }

            $names = [];
            foreach ($value as $entry) {
                if ($name = $this->map_name($entry)) {
                    $names[] = $name;
                }
            }
            return $names;
        }

        protected function map_name($entry): ?array
        {
            if (is_string($entry)) {
                return $this->parse_name($entry);
            }
            if (!is_array($entry)) {
                return null;
            }

            $family = $entry['family'] ?? $entry['familyName'] ?? $entry['last_name'] ?? '';
            $given = $entry['given'] ?? $entry['givenName'] ?? $entry['first_name'] ?? '';

            if ($family !== '' || $given !== '') {
                return array_filter(['family' => trim((string)$family), 'given' => trim((string)$given)]);
            }

            $name = trim((string)($entry['literal'] ?? $entry['name'] ?? ''));
            if ($name === '') {
                return null;
            }

            // Organisations stay in one piece; persons are split.
            $isOrganisation = in_array($entry['@type'] ?? $entry['type'] ?? '', ['Organization', 'Corporation', 'organization'], true);
            return $isOrganisation ? ['literal' => $name] : $this->parse_name($name);
        }

        /** "Last, First" or "First Last" (last token = family name). */
        protected function parse_name(string $name): ?array
        {
            $name = trim(preg_replace('/\s+/u', ' ', $name));
            if ($name === '') {
                return null;
            }
            if (str_contains($name, ',')) {
                [$family, $given] = array_map('trim', explode(',', $name, 2));
                return array_filter(['family' => $family, 'given' => $given]);
            }
            $tokens = explode(' ', $name);
            if (count($tokens) === 1) {
                return ['literal' => $name];
            }
            $family = array_pop($tokens);
            return ['family' => $family, 'given' => implode(' ', $tokens)];
        }

        /** ISO-like date => CSL date-parts, keeping year/month precision. */
        protected function map_date($value): ?array
        {
            $value = is_array($value) ? (string)reset($value) : trim((string)$value);
            if ($value === '') {
                return null;
            }
            if (preg_match('/^(\d{4})(?:-(\d{1,2})(?:-(\d{1,2}))?)?/', $value, $m)) {
                $parts = [(int)$m[1]];
                if (!empty($m[2])) {
                    $parts[] = (int)$m[2];
                    if (!empty($m[3])) {
                        $parts[] = (int)$m[3];
                    }
                }
                return ['date-parts' => [$parts]];
            }
            $ts = strtotime($value);
            return $ts
                ? ['date-parts' => [[(int)gmdate('Y', $ts), (int)gmdate('n', $ts), (int)gmdate('j', $ts)]]]
                : ['literal' => $value];
        }

        protected function map_publisher_name($publisher): ?string
        {
            if (is_array($publisher)) {
                $publisher = $publisher['name'] ?? null;
            }
            return $publisher ? (string)$publisher : null;
        }

        /** Bare DOI from a string, a URL, or the PropertyValue array produced by map_schema_value_doi(). */
        protected function map_doi($value): ?string
        {
            if (is_array($value)) {
                $value = $value['value'] ?? '';
            }
            return preg_match('#(10\.\d{4,9}/[^\s"<>]+)#', (string)$value, $m) ? rtrim($m[1], '.,;)') : null;
        }
    }
}