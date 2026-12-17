<?php

namespace OES\Rest;

if (!class_exists(__NAMESPACE__ . '\Post_RDF', false) && class_exists(__NAMESPACE__ . '\Post', false)) {

    /**
     * RDF (Resource Description Framework) is a W3C standard for representing information as simple
     * subject–predicate–object statements. Every entity is identified by an IRI and linked to related entities,
     * which forms a graph of interconnected data rather than isolated records.
     *
     * This class builds that graph from a post and writes it as Turtle (text/turtle) with a built-in serializer.
     * get_data() still returns the same graph as a JSON-LD-shaped array, so it also works with export_json().
     */
    class Post_RDF extends \OES\Rest\Post
    {
        /** In RDF, identifiers must be absolute IRIs: never export relative paths. */
        protected bool $relative_path = false;

        // ----------------------------------------------------------------------------------------------------
        // Output
        // ----------------------------------------------------------------------------------------------------

        /**
         * Sends the post as Turtle.
         */
        public function echo_turtle(): void
        {
            header('Content-Type: text/turtle; charset=utf-8');
            echo $this->get_turtle();
        }

        /**
         * Returns the post as a Turtle document.
         */
        public function get_turtle(): string
        {
            $document = $this->get_data();
            $context = $document['@context'] ?? [];
            unset($document['@context']);

            $prefixes = ['schema' => $context['@vocab'] ?? 'https://schema.org/'];
            foreach ($context as $key => $value) {
                if (is_string($value) && $key !== '' && $key[0] !== '@') {
                    $prefixes[$key] = $value;
                }
            }

            $writer = new Turtle_Writer($prefixes, $context['@base'] ?? '', $document['@id'] ?? '');
            $writer->add_node($document);

            return $writer->serialize();
        }

        /**
         * The graph as a JSON-LD-shaped array (the single source for the Turtle output).
         */
        public function get_data(): array
        {
            $mentions = array_values($this->data['relations'] ?? []);
            $mentions[] = $this->data['related_content'] ?? [];

            $doi = $this->data['doi'] ?? null;
            $doiValue = is_array($doi) ? ($doi['value'] ?? null) : $doi;
            $doiUrl = (is_string($doiValue) && preg_match('#^10\.\d{4,9}/\S+$#', $doiValue))
                ? 'https://doi.org/' . $doiValue
                : null;

            $status = oes_get_field('field_oes_status', $this->post);
            if (is_array($status)) {
                $status = $status['value'] ?? null;
            }

            return oes_remove_empty_from_array([
                '@context' => $this->prepare_context(),
                '@type' => $this->data['schema'] ?? 'CreativeWork',
                '@id' => $this->data['url'] ?? null,
                'url' => $this->data['url'] ?? null,
                'identifier' => $this->data['doi'] ?? null,
                'sameAs' => $doiUrl,
                'headline' => $this->data['title'] ?? null,
                'name' => $this->data['name'] ?? null,
                'inLanguage' => $this->data['language'] ?? null,
                'datePublished' => $this->data['pub_date'] ?? null,
                'dateModified' => $this->data['edit_date'] ?? null,
                'version' => $this->data['version_field'] ?? null,
                'license' => $this->data['licence'] ?? null,
                'isAccessibleForFree' => true,
                'publisher' => $this->data['publisher'] ?? null,
                'oes:status' => $status,
                'description' => $this->data['excerpt'] ?? null,
                'author' => $this->data['authors'] ?? null,
                'contributor' => $this->data['creators'] ?? null,
                'translator' => $this->data['translators'] ?? null,
                'editor' => $this->data['editors'] ?? null,
                'about' => $this->data['terms'] ?? null,
                'image' => $this->data['featured_image'][0] ?? null,
                'associatedMedia' => array_values($this->data['images'] ?? []),
                'workExample' => $this->data['versions'] ?? null,
                'workTranslation' => $this->data['translations'] ?? null,
                'mentions' => array_merge(...array_filter($mentions, 'is_array')),
                'hasPart' => $this->data['content'] ?? null,
                'oes:citations' => array_values($this->data['notes'] ?? []),
                'oes:externals' => array_values($this->data['externals'] ?? [])
            ]);
        }

        protected function prepare_context(): array
        {
            $base = $this->data['base'] ?? '';

            return $this->clean([
                '@vocab' => 'https://schema.org/',
                // The OES vocabulary: classes/properties used with the oes: prefix (oes:Note, oes:status, ...)
                'oes' => function_exists('rest_url') ? rest_url('oes/v1/vocab') . '#' : $base . '/oes/v1/vocab#',
                '@base' => $base ?: null
            ]);
        }

        // ----------------------------------------------------------------------------------------------------
        // Mapping of values (called by the Post base class while the data is prepared)
        // ----------------------------------------------------------------------------------------------------

        /**
         * RDF language tags follow BCP 47 ("de-DE"), not WordPress locales ("de_DE").
         */
        protected function format_language(string $language): string
        {
            return str_replace('_', '-', parent::format_language($language));
        }

        protected function map_publisher(array $data): array
        {
            return $this->clean([
                '@id' => $data['url'] ?? null,
                '@type' => $data['type'] ?? 'Organization',
                'name' => $data['name'] ?? null,
                'url' => $data['url'] ?? null,
                'description' => $data['description'] ?? null,
            ]);
        }

        protected function map_schema_value_doi($preparedValue)
        {
            if (!is_string($preparedValue)) {
                return $preparedValue;
            }

            return [
                '@type' => 'PropertyValue',
                'propertyID' => 'DOI',
                'value' => preg_replace('#^https?://(dx\.)?doi\.org/#i', '', trim($preparedValue))
            ];
        }

        protected function map_section(array $section): array
        {
            $url = $this->data['url'] ?? '';
            $id = $section['id'] ?? null;

            return $this->clean([
                // A section with an anchor gets its own IRI: <post#anchor>
                '@id' => ($url && $id) ? $url . '#' . rawurlencode((string)$id) : null,
                '@type' => 'WebPageElement',
                'position' => isset($section['nr']) ? (int)$section['nr'] : null,
                'identifier' => $id,
                'headline' => $section['headline'] ?? null,
                'inLanguage' => $this->data['language'] ?? null,
                'text' => $section['text'] ?? null,
                'citation' => array_merge(
                    oes_dedupe_by_key($section['externals'] ?? [], '@id'),
                    $section['notes'] ?? []
                ),
                'mentions' => oes_dedupe_by_key($section['refs'] ?? [], '@id')
            ]);
        }

        protected function map_note_link(string $noteText, int $count, string $marker): array
        {
            $url = $this->data['url'] ?? '';

            return $this->clean([
                // Absolute IRI: a bare "#popup1" would resolve against the URL of the export, not the post.
                '@id' => $url ? $url . '#popup' . $count : null,
                '@type' => ['CreativeWork', 'oes:Note'],
                'position' => $count,
                'inLanguage' => $this->data['language'] ?? null,
                'text' => $noteText,
            ]);
        }

        protected function map_external_link_object(array $object): array
        {
            $url = $object['url'] ?? null;

            if (!$url) {
                return [];
            }

            return $this->clean([
                '@id' => $url,
                '@type' => 'CreativeWork',
                'name' => $this->prepare_text($object['text'] ?? ''),
            ]);
        }

        protected function map_post_object(array $postData): array
        {
            $id = $postData['url'] ?? null;

            if (!$id) {
                return [];
            }

            return $this->clean([
                '@id' => $id,
                '@type' => $postData['type'] ?? 'Thing',
                'name' => $postData['name'] ?? null,
                'version' => $postData['version'] ?? null,
                'inLanguage' => $postData['language'] ?? null,
                'startDate' => $postData['startDate'] ?? null,
                'endDate' => $postData['endDate'] ?? null,
            ]);
        }

        protected function map_term_object(array $termData): array
        {
            $id = $termData['url'] ?? null;

            if (!$id) {
                return [];
            }

            return $this->clean([
                '@id' => $id,
                '@type' => 'DefinedTerm',
                'name' => $termData['name'] ?? null
            ]);
        }

        protected function map_image_object(array $image): array
        {
            $url = $image['url'] ?? null;

            if (!$url) {
                return [];
            }

            return $this->clean([
                '@id' => $url,
                '@type' => 'ImageObject',
                'contentUrl' => $url,
                'name' => $image['name'] ?? null,
            ]);
        }

        /**
         * Removes null, empty strings and empty arrays (but keeps 0 and false, unlike array_filter()).
         */
        protected function clean(array $data): array
        {
            return array_filter($data, fn($value) => $value !== null && $value !== '' && $value !== []);
        }
    }
}