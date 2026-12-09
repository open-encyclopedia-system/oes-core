<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use function OES\Formula\calculate_value;
use function OES\Versioning\get_translation_id;
use function OES\Versioning\get_all_version_ids;
use function OES\Versioning\get_current_version_id;

if (!class_exists('OES_Post', false)) {

    /**
     * Class OES_Post
     *
     * This class prepares a post type for display in the frontend theme.
     */
    class OES_Post extends OES_Object
    {
        /* @oesLegacy Methods for classic themes live in this trait. */
        use OES_Post_Classic_Behavior;

        /** @var false|string $post_type The post type. */
        public $post_type = '';

        /** @var false|string $post_type_label The post type label. */
        public $post_type_label = '';

        /** @var false|int $parent_ID The parent post id connected to the post id. */
        public $parent_ID = 0;

        /** @var array $translations The translations */
        public array $translations = [];

        /** @var bool|mixed The current version of this post (applies if post is version controlled). */
        public $current_version = false;

        /** @var array $fields The post fields. */
        public array $fields = [];


        /** @inheritdoc */
        public function set_parameters(): void
        {
            $this->post_type = get_post_type($this->object_ID);

            if ($this->post_type) {
                $this->post_type_label = oes_get_post_type_label($this->post_type);
            }

            $this->language = $this->get_language();

            $this->set_title();
            $this->set_schema_type();
            $this->set_version_information();
            $this->set_part_of_index_pages();

            $this->theme_labels = array_merge(oes_get_theme_labels(), oes_get_post_type_param($this->post_type, 'theme_labels', []));

            $this->set_fields();
            $this->set_data();
            $this->additional_archive_data = $this->set_additional_archive_data();
        }

        /** @inheritdoc */
        public function get_language(): string
        {
            if (!oes_has_multiple_languages() || empty($this->post_type)) {
                return 'language0';
            }

            $language = oes_get_post_language($this->object_ID, $this->post_type);
            return oes_normalize_language($language);
        }

        /**
         * Set the OES type for the object.
         *
         * @return void
         */
        public function set_schema_type(): void
        {
            $this->type = oes_get_post_type_param($this->post_type, 'type' ,'other');
            $this->schema = oes_get_post_type_param($this->post_type, 'schema', 'Thing');
        }

        /** @inheritdoc */
        public function set_object_id(int $objectID): void
        {
            $this->object_ID = (false === get_post_status($objectID)) ? get_the_ID() : $objectID;
        }

        /**
         * Set version information of this post.
         */
        public function set_version_information(): void
        {
            if(!$this->object_ID){
                return;
            }

            $this->parent_ID = oes_get_parent_id($this->object_ID);

            if ($this->parent_ID) {
                $this->set_version_data_from_parent($this->parent_ID);
            } else {
                $this->set_translations_from_field();
            }
        }

        /**
         * Resolves the current version and the translated version for a version object.
         *
         * @param int $parentID The ID of the parent post.
         * @return void
         */
        private function set_version_data_from_parent(int $parentID): void
        {
            $currentVersion = get_current_version_id($parentID);
            if ($currentVersion) {
                $this->current_version = $currentVersion;
            }

            $translationParent = get_translation_id($parentID);
            if (!$translationParent) {
                return;
            }

            $translationVersion = get_current_version_id($translationParent);
            if (!$translationVersion) {
                return;
            }

            $this->add_translation(
                $translationVersion,
                oes_get_post_language($translationVersion) ?: oes_get_post_language($translationParent)
            );
        }

        /**
         * Reads the translations of a parent object from its translations field.
         *
         * @return void
         */
        private function set_translations_from_field(): void
        {
            $field = oes_get_field('field_' . $this->post_type . '__translations', $this->object_ID);
            if (!is_array($field)) {
                return;
            }

            foreach ($field as $post) {
                $id = $post instanceof \WP_Post ? $post->ID : $post;
                if (!$id) {
                    continue;
                }

                $this->add_translation((int)$id, oes_get_post_language($id));
            }
        }

        /**
         * Appends a translation entry.
         *
         * @param int         $id       The post ID of the translation.
         * @param string|bool $language The language of the translation, or false if it could not be determined.
         * @return void
         */
        private function add_translation(int $id, $language): void
        {
            $this->translations[] = [
                'id'       => $id,
                'language' => $language,
            ];
        }

        /**
         * Sets the field information of this post.
         *
         * @return void
         */
        public function set_fields(): void
        {
            foreach ($this->get_field_definitions() as $fieldKey => $field) {
                $this->set_single_field($fieldKey, $field);
            }
        }

        /**
         * Collects the field definitions to process for this post type.
         *
         * @return array<string, array> Field definitions keyed by field key.
         */
        private function get_field_definitions(): array
        {
            if (!$this->skip_single_processing) {
                return (array)oes_get_post_type_param($this->post_type, 'field_options');
            }

            $fields = [];
            foreach ((array)oes_get_post_type_param($this->post_type, 'archive') as $fieldKey) {
                $fields[$fieldKey] = oes_get_post_type_field_config($this->post_type, $fieldKey);
            }

            return $fields;
        }

        /**
         * Sets a single field of this post, containing field information.
         *
         * @param string $key   The field key.
         * @param array  $field Additional field information. Valid parameters are e.g.:
         *                      'indicator'          The field indicator (short name used for access).
         *                      'label'              The field label.
         *                      'language_dependent' Whether a language-specific field variant may exist.
         * @return void
         */
        public function set_single_field(string $key, array $field = []): void
        {
            $fieldIndicator = $field['indicator'] ?? $key;

            $key = $this->resolve_language_field_key($key, $field);

            $fieldObject = oes_get_field_object($key, $this->object_ID);
            if (!$fieldObject) {
                return;
            }

            $type = $fieldObject['type'] ?? false;

            $this->fields[$fieldIndicator] = [
                'key'             => $key,
                'label'           => $this->get_field_label($key),
                'type'            => $type,
                'further_options' => array_diff_key($field, ['label' => true]),
                'relationships'   => $type === 'relationship' ? ($fieldObject['post_type'] ?? false) : false,
            ];
        }

        /**
         * Returns the language-specific field key if one is configured and has a value.
         *
         * @param string $key   The base field key.
         * @param array  $field The field configuration.
         * @return string The language-specific key (e.g. 'title_language1') or the original key.
         */
        private function resolve_language_field_key(string $key, array $field): string
        {
            if (empty($field['language_dependent'])) {
                return $key;
            }

            $language = oes_normalize_language();
            if ($language === 'language0') {
                return $key;
            }

            $languageKey = $key . '_' . $language;

            return oes_get_field($languageKey, $this->object_ID) ? $languageKey : $key;
        }

        /**
         * Check if field value is not empty.
         *
         * @param string $fieldKey The field key.
         * @return bool Return if the field value is empty or not.
         */
        public function check_if_field_not_empty(string $fieldKey): bool
        {
            return (isset($this->fields[$fieldKey]['value']) && !empty($this->fields[$fieldKey]['value']));
        }

        /**
         * Get field label in specific language. Default is the post language.
         *
         * @param string $fieldKey The field key.
         * @param string $language The language. Default is the page language.
         * @return mixed Returns label or field key if not found.
         */
        public function get_field_label(string $fieldKey, string $language = '')
        {
            return oes_get_post_type_field_label($this->post_type, $fieldKey, $language);
        }

        /**
         * Check if post should be excluded from e.g. archive list view. Per default posts are excluded that are
         * version controlled and are not the current version.
         *
         * @return bool Return if the post is hidden.
         */
        public function check_if_post_is_hidden(): bool
        {
            return $this->current_version && $this->object_ID != $this->current_version;
        }

        /**
         * Sets the display data of this post.
         *
         * @return void
         */
        public function set_data(): void
        {
            $this->set_field_display_values();

            foreach ((array)oes_get_post_type_param($this->post_type, 'archive') as $fieldKey) {
                $this->add_archive_data($fieldKey);
            }
        }

        /**
         * Merges the display value of each field into its field information.
         *
         * @return void
         */
        private function set_field_display_values(): void
        {
            foreach ($this->fields as $fieldIndicator => $field) {
                $valueForDisplay = oes_get_field_display_value_array(
                    $field['key'],
                    $this->object_ID,
                    ['list-class' => 'oes-field-value-list']
                );

                $this->fields[$fieldIndicator] = array_merge($field, (array)$valueForDisplay);
            }
        }

        /**
         * Add archive data.
         *
         * @param string $fieldKey
         * @return void
         */
        protected function add_archive_data(string $fieldKey): void
        {
            $data = $this->get_meta_or_archive_field_data($fieldKey, 'archive');
            if (!empty($data)) {
                $this->archive_data[$fieldKey] = $data;
            }
        }

        /**
         * Set additional data (for theme display).
         *
         * @return bool|string Return additional data for archive list.
         */
        public function set_additional_archive_data()
        {
            return false;
        }

        /**
         * Get archive data for this post. Archive data should have the syntax ['label', 'value'].
         */
        public function get_archive_data(): array
        {
            return $this->archive_data;
        }

        /**
         * Get content for featured post block. Default is title and excerpt.
         *
         * @param array $args Custom parameters.
         * @return string Returns the featured post content.
         */
        public function get_html_featured_post(array $args): string
        {
            return !empty($args['title'] ?? '') ?
                $args['title'] :
                ($this->title .
                    '<div class="oes-featured-post-excerpt">' . get_the_excerpt($this->object_ID) . '</div>');
        }

        /**
         * Get author info (e.g. for cover info).
         *
         * @param array $args Additional arguments like author field keys.
         * @return string The author info.
         *
         * @oesDevelopment: sort alphabetically with multiple fields
         */
        public function get_author_info(array $args = []): string
        {
            $authorFields = $args['authors'] ?? [];
            if (empty($authorFields)) {
                return '';
            }

            $sorted = (bool)($args['sorting'] ?? false);
            $includeOrcid = (bool)($args['orcid'] ?? false);
            $labels = $args['labels'] ?? false;

            foreach ($authorFields as $authorFieldKey) {

                if (!$includeOrcid) {

                    if (str_starts_with($authorFieldKey, 'parent__')) {
                        $authorList = oes_get_field_display_value(
                            substr($authorFieldKey, 8),
                            $this->parent_ID,
                            ['list-class' => 'oes-field-value-list', 'sort' => $sorted],
                        );

                    } elseif (is_array($this->fields[$authorFieldKey]['value'] ?? []) && !$sorted) {
                        $authorList = oes_get_field_display_value(
                            $authorFieldKey,
                            $this->object_ID,
                            ['list-class' => 'oes-field-value-list', 'sort' => false]
                        );
                    } else {
                        $authorList = $this->fields[$authorFieldKey]['value-display'] ?? '';
                    }
                } else {

                    if (str_starts_with($authorFieldKey, 'parent__')) {
                        $authorIDs = oes_get_field($authorFieldKey, $this->object_ID);
                    } else {
                        $authorIDs = $this->fields[$authorFieldKey]['value'] ?? [];
                    }

                    if (empty($authorIDs)) {
                        continue;
                    }

                    if(is_array($authorIDs)) {
                        $authorList = $this->get_author_list_with_orcid($authorIDs, $sorted);
                    }
                    elseif (is_string($authorIDs)) {
                        $authorList = $authorIDs;
                    }
                    else {
                        $authorList = '<span class="oes-author-byline__link">' . $this->fields[$authorFieldKey]['value-display'] . '</span>';
                    }
                }

                if (!empty($authorList)) {
                    $authorsArray[] = $authorList;
                }
            }

            if (empty($authorsArray)) {
                return '';
            }

            $authorsString = implode('</div><div class="oes-author-byline__group">', $authorsArray);
            if (empty($authorsString)) {
                return '';
            }

            $prefix = '';
            if($labels) {

                $prefixString = $this->get_label($labels, 'single__sub_line__author_by');

                if(!empty($prefixString)) {
                    $prefix = '<span class="oes-author-byline__by">' . esc_html($prefixString) . '</span>';
                }
            }

            $classes[] = 'oes-author-byline';
            if($includeOrcid){
                $classes[] = 'oes-author-byline-include-orcid';
            }

            return '<div class="' . esc_attr(implode(' ', $classes)) . '">' .
                $prefix .
                '<div class="oes-author-byline__container">' .
                '<div class="oes-author-byline__group">' . $authorsString . '</div>' .
                '</div>' .
                '</div>';
        }

        /**
         * Build a sorted <ul> of authors with ORCID info where available.
         *
         * @param array $authorIDs Array of author post IDs or WP_Post objects.
         * @param bool $sorted Whether to sort by sorting title.
         * @return string The rendered list, or empty string if no valid authors.
         */
        private function get_author_list_with_orcid(array $authorIDs, bool $sorted): string
        {
            $collectSingleAuthors = [];
            $orcidField = false;

            foreach ($authorIDs as $authorID) {

                if (!$orcidField) {
                    $postType = $authorID instanceof WP_Post
                        ? $authorID->post_type
                        : get_post_type($authorID);

                    if ($postType) {
                        $orcidField = oes_get_post_type_param($postType, 'orcid');
                    }
                }

                if (!$orcidField) {
                    continue;
                }

                $orcidID = oes_get_field($orcidField, $authorID);
                $sortingTitle = oes_get_display_title_sorting($authorID);

                $collectSingleAuthors[$sortingTitle . $authorID] = [
                    'permalink' => get_permalink($authorID),
                    'title' => oes_get_display_title($authorID),
                    'orcidID' => $orcidID,
                ];
            }

            if (empty($collectSingleAuthors)) {
                return '';
            }

            if ($sorted) {
                ksort($collectSingleAuthors);
            }

            $singleAuthors = '';
            foreach ($collectSingleAuthors as $author) {
                $singleAuthors .= $this->format_author_entry($author);
            }

            return '<ul class="oes-field-value-list">' . $singleAuthors . '</ul>';
        }

        /**
         * Render a single author's list item, with ORCID link if available.
         *
         * @param array $author Associative array with 'permalink', 'title', 'orcidID'.
         * @return string
         */
        private function format_author_entry(array $author): string
        {
            $permalink = esc_url($author['permalink']);
            $title = esc_html($author['title']);
            $orcidID = $author['orcidID'];

            if (!empty($orcidID) && is_string($orcidID)) {
                $orcidUrl = esc_url('https://orcid.org/' . $orcidID);
                $orcidLabel = esc_html('https://orcid.org/' . $orcidID);
                return sprintf(
                    '<li><a href="%s" class="oes-author-byline__link">%s</a><a href="%s" class="oes-author-byline__orcid">%s</a></li>',
                    $permalink,
                    $title,
                    $orcidUrl,
                    $orcidLabel
                );
            }

            return sprintf('<li><a href="%s" class="oes-author-byline__link">%s</a></li>', $permalink, $title);
        }

        /**
         * Get version info (e.g. for cover info).
         *
         * @param string $publicationDateFieldKey The publication field key.
         * @param string $editDateFieldKey The edit date field key.
         * @param array $args Additional information. Valid arguments are:
         *  'version-field' :   Field key for version field.
         *  'date-locale'   :   Date locale for date display via IntlDateFormatter. Default is 'en_BE'.
         *  'date-type'     :   Date type for date display. Default is 1.
         *  'time-type'     :   Time type for date display. Default is -1.
         *  'style'         :   List style.
         * @return string
         */
        public function get_version_info(
            string $publicationDateFieldKey = '',
            string $editDateFieldKey = '',
            array  $args = []): string
        {

            $furtherInformation = $this->collect_version_info($publicationDateFieldKey, $editDateFieldKey, $args);

            if (empty($furtherInformation)) {
                return '';
            }

            switch ($args['style'] ?? 'default') {

                case 'is-style-table':
                    $versionInfoContent = '<table>';
                    foreach ($furtherInformation as $info)
                        $versionInfoContent .= '<tr>' .
                            '<th>' . $info['label'] . '</th>' .
                            '<td>' . $info['value-display'] . '</td>' .
                            '</tr>';
                    $versionInfoContent .= '</table>';
                    break;

                case 'is-style-oes-list':
                    $versionInfoContent = '<ul class="oes-vertical-list">';
                    foreach ($furtherInformation as $info)
                        $versionInfoContent .= '<li>' . $info['label'] . ' ' . $info['value-display'] . '</li>';
                    $versionInfoContent .= '</ul>';
                    break;

                case 'is-style-oes-default':
                default:
                    $versionInfoContent = '<ul class="oes-horizontal-list">';
                    foreach ($furtherInformation as $info)
                        $versionInfoContent .= '<li>' . $info['label'] . ' ' . $info['value-display'] . '</li>';
                    $versionInfoContent .= '</ul>';
                    break;

            }

            return '<div class="oes-version-info">' . $versionInfoContent . '</div>';
        }

        /**
         * Prepares the version info (e.g. for the cover info).
         *
         * @param string $publicationDateFieldKey The publication date field key.
         * @param string $editDateFieldKey        The edit date field key.
         * @param array  $args                    Additional information. Valid arguments are:
         *  'version-field' : Field key of the version field (default 'field_oes_post_version').
         *  'date-locale'   : Date locale for IntlDateFormatter (default: locale of the language, else 'en_BE').
         *  'date-type'     : Date type for date display (default -1).
         *  'time-type'     : Time type for date display (default -1).
         *  'skip-version'  : If set (any value, even false), the version is not collected.
         * @return array<string, array{label: string, value-display: string}> The info rows, keyed by field key.
         */
        public function collect_version_info(
            string $publicationDateFieldKey = '',
            string $editDateFieldKey = '',
            array  $args = []): array
        {
            $dateLocale = $args['date-locale'] ?? oes_get_language_param('', 'locale', 'en_BE');
            $dateType = $args['date-type'] ?? -1;
            $timeType = $args['time-type'] ?? -1;
            $versionFieldKey = $args['version-field'] ?? 'field_oes_post_version';

            $info = [];

            if (!isset($args['skip-version']) && $this->check_if_field_not_empty($versionFieldKey)) {
                $info[$versionFieldKey] = [
                    'label'         => $this->get_version_label($versionFieldKey),
                    'value-display' => ''
                ];
            }

            $publishedDate = '';
            if ($this->check_if_field_not_empty($publicationDateFieldKey)) {
                $publishedDate = $this->format_date_field($publicationDateFieldKey, $dateLocale, $dateType, $timeType);

                $info[$publicationDateFieldKey] = [
                    'label'         => $this->get_field_label($publicationDateFieldKey),
                    'value-display' => $publishedDate
                ];
            }

            if ($this->check_if_field_not_empty($editDateFieldKey)) {
                $editedDate = $this->format_date_field($editDateFieldKey, $dateLocale, $dateType, $timeType);

                if ($editedDate !== '' && $editedDate !== $publishedDate) {
                    $info[$editDateFieldKey] = [
                        'label'         => $this->get_field_label($editDateFieldKey),
                        'value-display' => $editedDate
                    ];
                }
            }

            return $info;
        }

        /**
         * Gets the label of the version row. If the post is a version with other published
         * versions, the label contains a selector to switch between them.
         *
         * @param string $versionFieldKey The version field key.
         * @return string The label HTML.
         */
        private function get_version_label(string $versionFieldKey): string
        {
            $fieldLabel = $this->get_field_label($versionFieldKey);

            if (!$this->parent_ID) {
                return $fieldLabel;
            }

            $currentValue = $this->fields[$versionFieldKey]['value-display'] ?? '';
            $allVersions = $this->get_all_versions(['publish']);

            if (empty($allVersions)) {
                return $fieldLabel . '  ' . $currentValue;
            }

            if (!$this->block_theme) {
                return $this->get_version_selector_label_classic($allVersions, $fieldLabel . ' ', $versionFieldKey);
            }

            $links = [];
            foreach ($allVersions as $version) {
                $links[] = sprintf('<a href="%s">%s</a>',
                    esc_url($version['permalink']),
                    $fieldLabel . ' ' . $version['version']
                );
            }

            $separator = apply_filters('oes/post_get_version_info_separator', '|');

            return \OES\Popup\get_single_html(
                'oes-version-list',
                $fieldLabel . ' ' . $currentValue,
                implode($separator, $links)
            );
        }

        /**
         * Gets the formatted date of a date field.
         *
         * @param string $fieldKey The field key (a key of $this->fields).
         * @param string $locale   The date locale.
         * @param int    $dateType The IntlDateFormatter date type.
         * @param int    $timeType The IntlDateFormatter time type.
         * @return string The formatted date, or an empty string if the field has no value.
         */
        private function format_date_field(string $fieldKey, string $locale, int $dateType, int $timeType): string
        {
            $value = $this->fields[$fieldKey]['value'] ?? '';

            return empty($value)
                ? ''
                : (string)oes_convert_date_to_formatted_string($value, $locale, $dateType, $timeType);
        }

        /**
         * Get translation info (e.g. for cover info).
         *
         * @param array $args Additional parameter.
         * @return string The translation info.
         */
        public function get_translation_info(array $args = []): string
        {
            if (empty($this->translations)) {
                return '';
            }

            global $oes_language;
            $links = [];
            foreach ($this->translations as $translation) {
                if (($translation['id'] ?? false) && ($translation['language'] != $oes_language)) {
                    $languageLabel = oes_get_language_param($translation['language'], 'label');
                    $links[] = '<a class="oes-translation-info" href="' .
                        get_permalink($translation['id']) . '?oes-language-switch=' . $translation['language'] . '">' .
                        oes_get_display_title($translation['id']) .
                        (empty($languageLabel) ? '' : '<span>' . $languageLabel . '</span>') .
                        '</a>';
                }
            }

            if (empty($links)) {
                return '';
            }

            return '<div class="oes-translation-link">' .
                $this->get_label($args['labels'] ?? [], 'single__sub_line__translation') .
                implode(', ', $links) .
                '</div>';
        }


        /**
         * Gets the HTML representation of the citation field.
         *
         * The citation is taken from a field. If that field is empty or contains 'generate',
         * it is built from the 'pattern' configured for the post type.
         *
         * @param array $args Optional parameters:
         *                    'field'      string The field key (default: 'citation' setting of the post type).
         *                    'header'     string Header text (default: theme label).
         *                    'separator'  string Separator used when generating from the pattern.
         *                    'labels'     array  Labels used to look up the default header.
         *                    'level'      int    Header level (default 2).
         *                    'position'   int    Position in the table of contents (default 2).
         *                    'add-number' bool   Add a number to the header.
         *                    'add-to-toc' bool   Add the header to the table of contents (default true).
         * @return string The HTML, or an empty string if there is no citation.
         */
        public function get_citation_html(array $args = []): string
        {
            $args = array_merge(['field' => '', 'header' => '', 'separator' => ''], $args);

            $config = oes_get_post_type_param($this->post_type, 'citation');
            $fieldKey = $args['field'] ?: $this->get_citation_field_key($config);

            $citation = '';
            if ($fieldKey) {
                $fieldValue = isset($this->fields[$fieldKey])
                    ? ($this->fields[$fieldKey]['value-display'] ?? false)
                    : oes_get_field_display_value($fieldKey, $this->object_ID);

                if ($fieldValue === 'empty') {
                    return '';
                }

                if (!empty($fieldValue) && !in_array($fieldValue, ['generate', '<p>generate</p>'], true)) {
                    $citation = $fieldValue;
                }
            }

            $pattern = $this->modify_citation_pattern(
                is_array($config) && is_array($config['pattern'] ?? null) ? $config['pattern'] : []
            );

            $needsGeneration = empty($citation) ||
                (is_string($citation) && trim(strip_tags($citation)) === 'generate');

            if ($needsGeneration && !empty($pattern)) {
                $citation = calculate_value($pattern, $this->object_ID, $args['separator']);
            }

            $citation = $this->modify_citation_value($citation, $pattern);
            if (empty($citation)) {
                return '';
            }

            return '<div class="oes-citation">' .
                $this->get_citation_header_html($args) .
                '<p>' . $citation . '</p>' .
                '</div>';
        }

        /**
         * Gets the citation field key from the 'citation' setting of the post type.
         *
         * The setting is either the field key itself, 'none', or an array with 'field' and 'pattern'.
         *
         * @param mixed $config The 'citation' setting.
         * @return string The field key, or an empty string if none is configured.
         */
        private function get_citation_field_key($config): string
        {
            $fieldKey = is_array($config) ? ($config['field'] ?? '') : $config;

            return (is_string($fieldKey) && $fieldKey !== 'none') ? $fieldKey : '';
        }

        /**
         * Gets the header of the citation.
         *
         * @param array $args The arguments of get_citation_html().
         * @return string The header HTML, or an empty string if there is no header text.
         */
        private function get_citation_header_html(array $args): string
        {
            $headerText = (!empty($args['header']) && $args['header'] !== 'empty')
                ? $args['header']
                : $this->get_label($args['labels'] ?? [], 'single__toc__header_citation');

            if (empty($headerText)) {
                return '';
            }

            return $this->generate_table_of_contents_header(
                $headerText,
                $args['level'] ?? 2,
                [
                    'table-header-class' => 'oes-content-table-header' .
                        (isset($args['add-to-toc']) ? '' : ' oes-exclude-heading-from-toc'),
                    'position'   => $args['position'] ?? 2,
                    'add-number' => $args['add-number'] ?? false,
                    'add-to-toc' => $args['add-to-toc'] ?? true
                ]
            );
        }

        /**
         * Modify the citation pattern.
         *
         * @param array $pattern The citation pattern.
         * @return array The modified citation pattern.
         */
        public function modify_citation_pattern(array $pattern = []): array
        {
            /**
             * Filters the citation pattern before calculation the citation value.
             *
             * @param array $pattern The citation pattern.
             */
            return apply_filters('oes/post_citation_value_pattern_' . $this->post_type, $pattern);
        }

        /**
         * Modify the citation value.
         *
         * @param string $citation The citation value.
         * @param array $pattern The citation pattern.
         * @return string The modified citation.
         */
        public function modify_citation_value(string $citation = '', array $pattern = []): string
        {
            /**
             * Filters the citation value before displaying.
             *
             * @param string $citation The citation value.
             * @param array $pattern The citation pattern.
             * @param mixed $objectID The object ID.
             */
            return apply_filters('oes/post_citation_value', $citation, $pattern, $this->object_ID);
        }

        /**
         * Get repeater field as HTML representation for e.g. content.
         *
         * @param string $fieldKey The repeater field key.
         * @param string $header Optional header.
         * @param array $args Additional arguments.
         * @return string Return repeater field as HTML list.
         */
        public function get_repeater_field_html(
            string $fieldKey = '',
            string $header = 'empty',
            array  $args = []): string
        {
            if (!$this->check_if_field_not_empty($fieldKey)) {
                return '';
            }

            $entries = $this->fields[$fieldKey]['value'] ?? null;
            if (empty($entries) || !is_array($entries)) {
                return '';
            }

            $class = $args['li-class'] ?? 'oes-custom-indent';
            $subfield = $args['subfield'] ?? '';

            $items = '';
            foreach ($entries as $entry) {
                $values = $subfield
                    ? [oes_get_field($subfield, $entry)]
                    : (array)$entry;

                foreach ($values as $value) {
                    $items .= $this->get_repeater_list_item($value, $class);
                }
            }

            if ($items === '') {
                return '';
            }

            $headerHtml = ($header !== '' && $header !== 'empty')
                ? $this->generate_table_of_contents_header($header)
                : '';

            return '<div class="oes-repeater-value-as-content">' .
                $headerHtml .
                '<ul class="oes-vertical-list">' . $items . '</ul>' .
                '</div>';
        }

        /**
         * Builds one list item of a repeater field.
         *
         * @param mixed  $value The value to display (already prepared HTML or text).
         * @param string $class The class of the div inside the item.
         * @return string The HTML of the list item.
         */
        private function get_repeater_list_item($value, string $class): string
        {
            return '<li><div class="' . esc_attr($class) . '">' . $value . '</div></li>';
        }

        /**
         * Get HTML representation of end notes for the frontend.
         *
         * @param array $args Table parameter. Valid parameters are:
         *  'display-header'    : The header string. Default is 'End Notes'.
         *  'add-to-toc'        : Add header to table of contents. Default is true.
         *  'toc-level'         : If header is added to table of contents, define level. Default is 1.
         *  'add-number'        : Increment last table of contents number and add to header. Default is false.
         *
         * @return string Return the HTML table representation of note list.
         */
        public function get_html_notes(array $args = []): string
        {
            global $oesNotes;
            if (!isset($oesNotes[$this->object_ID])) {
                return '';
            }

            $header = '';
            $notesHeader = ($args['header'] ??
                $this->get_theme_label('single__toc__header_notes', 'Notes'));
            if (!empty($notesHeader)) {
                $header = $this->generate_table_of_contents_header(
                    $notesHeader,
                    $args['level'] ?? 2,
                    [
                        'table-header-class' => 'oes-content-table-header' .
                            (isset($args['add-to-toc']) ? '' : ' oes-exclude-heading-from-toc'),
                        'position' => $args['position'] ?? 2,
                        'add-to-toc' => $args['add-to-toc'] ?? true
                    ]);
            }

            return \OES\Popup\get_rendered_notes_list([
                'header' => $header
            ]);
        }

        /**
         * Modifies the display value of a field before it is added to the HTML representation of metadata.
         *
         * Applies the 'display_option' of the field (link, GND link, ...) and replaces
         * the display value of date fields by their label field, if one exists.
         *
         * @param array  $field The field information.
         * @param string $loop  The loop indicator (for filter).
         * @return array The modified field information.
         */
        public function modify_metadata_value(array $field, string $loop): array
        {
            $field = $this->modify_metadata($field, $loop);

            $field['value-display'] = $this->get_display_option_value($field);

            if (($field['type'] ?? '') === 'date_picker' && isset($field['key'])) {
                $dateLabel = $this->fields[$field['key'] . '_label']['value-display'] ?? '';
                if (!empty($dateLabel)) {
                    $field['value-display'] = $dateLabel;
                }
            }

            return $field;
        }

        /**
         * Gets the display value of a field after applying its 'display_option'.
         *
         * @param array $field The field information.
         * @return mixed The display value (unchanged if no option applies).
         */
        private function get_display_option_value(array $field)
        {
            $options = $field['further_options'] ?? [];
            $displayOption = $options['display_option'] ?? 'none';
            $display = $field['value-display'] ?? null;

            //@oesDevelopment: for all lod, not only gnd
            switch ($displayOption) {

                case 'is_link':
                    $url = ($options['display_prefix'] ?? '') . ($field['db_value'] ?? $field['value'] ?? '');
                    return $this->get_external_link($url, (string)$display);

                case 'gnd_id':
                    $gndUrl = 'https://d-nb.info/gnd/' . ($field['value'] ?? '');
                    return $this->get_external_link($gndUrl, (string)($field['value'] ?? ''));

                case 'gnd_shortcode':
                    $gndUrl = 'https://d-nb.info/gnd/' . ($field['value'] ?? '');
                    return $this->get_external_link($gndUrl, $gndUrl) .
                        '[gndlink id="' . ($field['value'] ?? '') . '" label=""]';

                default:
                    return $display;
            }
        }

        /**
         * Builds a link that opens in a new tab.
         *
         * @param string $url   The link target.
         * @param string $label The link text (HTML allowed, as for all display values).
         * @return string The HTML of the link.
         */
        private function get_external_link(string $url, string $label): string
        {
            return sprintf('<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url($url), $label);
        }

        /**
         * Modify field data before adding it to the HTML representation of metadata.
         *
         * @param array $field The field information.
         * @param string $loop The loop indicator (for filter).
         *
         * @return array Returns the modified field information.
         */
        public function modify_metadata(array $field, string $loop): array
        {
            return $field;
        }

        /**
         * Modify array of field data before adding it to the HTML representation of metadata.
         *
         * @param array $metaFields An array containing all field information.
         * @return array Return updated metadata array
         */
        public function modify_metadata_array(array $metaFields): array
        {
            return $metaFields;
        }

        /**
         * Get HTML table representation of metadata.
         *
         * @param array $args The table parameter. Valid parameters are:
         *  'displayHeader'  : The header string. Default is 'Metadata'.
         *  'tableID'        : The CSS table id. Default is 'metadata'.
         *  'headerClass'    : The CSS header class. Default is 'oes-content-table-header'.
         *
         * @return string Return the HTML table representation of metadata.
         */
        public function get_html_metadata(array $args = []): string
        {
            if (empty($this->fields)) {
                return '';
            }

            return $this->get_html_metadata_block($args);
        }

        /**
         * Get HTML representation of metadata as table rows.
         *
         * @param array $args Additional arguments.
         * @return string Return HTML representation of metadata.
         * @oesDevelopment rename
         */
        public function get_html_metadata_table_string(array $args = []): string
        {
            $rows = $this->get_html_metadata_rows($args);
            $type = $args['type'] ?? 'table';

            $return = '';
            foreach ($rows as $row) {
                $label = $row['label'] ?? '';
                $value = $row['value'] ?? '';

                if ($value === '') {
                    continue;
                }

                if($type == 'list'){
                    $return .= sprintf(
                        '<li><span class="oes-list-label">%s</span><span class="oes-list-value">%s</span></li>',
                        $label,
                        $value
                    );
                }
                else {
                    $return .= sprintf(
                        '<tr><th>%s</th><td>%s</td></tr>',
                        $label,
                        $value
                    );
                }
            }

            return $return;
        }

        /**
         * Get HTML representation of metadata as table rows.
         *
         * @param array $args Additional arguments.
         * @return array Return HTML representation of metadata.
         */
        public function get_html_metadata_rows(array $args = []): array
        {
            $fields = $args['fields'] ?? oes_get_post_type_param($this->post_type, 'metadata');
            if (empty($fields) || !is_array($fields)) {
                return [];
            }

            $collectData = [];
            $position = 0;
            foreach ($fields as $fieldKey) {
                $position += 10;
                $metadata = $this->get_meta_or_archive_field_data($fieldKey, 'metadata');
                if ($metadata) {
                    $collectData[] = array_merge(['position' => $position], $metadata);
                }
            }

            $collectData = $this->modify_metadata_array($collectData);

            $rows = [];
            foreach ($collectData as $field) {
                $label = $field['label'] ?? '';
                $value = $field['value-display'] ?? ($field['value'] ?? '');

                $rows[] = [
                    'label' => $label,
                    'value' => $value
                ];
            }

            return $rows;
        }

        /**
         * Get the complete metadata HTML (header, container and rows) for the metadata block.
         *
         * The display type is derived from the block style: if $args['className'] contains
         * 'is-style-oes-list' the metadata is displayed as a list, otherwise as a table.
         *
         * @param array $args Block attributes and additional parameters.
         *                    - 'className'   (string) Block classes, including the 'is-style-*' class.
         *                    - 'labels'      (array)  Language labels for the header.
         *                    - 'include_toc' (bool)   Whether to add the header to the table of contents.
         * @return string Returns the HTML representation of the metadata.
         */
        public function get_html_metadata_block(array $args = []): string {

            $args['type'] = str_contains($args['className'] ?? '', 'is-style-oes-list') ? 'list': 'table';

            $data = $this->get_html_metadata_table_string($args);

            $divArgs = array_merge([
                'display-header' => isset($args['labels']) ? (oes_language_label_html($args['labels'])) : '',
                'add-to-toc' => $args['include_toc'] ?? false], $args);

            return $this->get_html_metadata_div($data, $divArgs);
        }

        /**
         * Get HTML representation of metadata.
         *
         * @param string $string The HTML representation of the rows.
         * @param array $args Additional parameters
         * @return string Returns the HTML representation of metadata.
         */
        public function get_html_metadata_div(string $string = '', array $args = []): string
        {
            if (empty($string)) {
                return '';
            }

            $header = '';
            if ($args['display-header'] ?? true) {
                $header = $this->generate_table_of_contents_header(
                    $args['display-header'] ?? 'Metadata',
                    $args['level'] ?? 2,
                    [
                        'table-header-class' => 'oes-content-table-header' .
                            (!empty($args['add-to-toc']) ? '' : ' oes-exclude-heading-from-toc'),
                        'position' => $args['position'] ?? 2,
                        'add-number' => $args['add-number'] ?? false,
                        'add-to-toc' => $args['add-to-toc'] ?? true
                    ]);
            }

            $isList = ($args['type'] ?? 'table') === 'list';
            $tag = $isList ? 'ul' : 'table';
            $class = $isList ? 'oes-list' : 'oes-metadata-table';

            return '<div class="oes-metadata">' .
                $header .
                '<div class="oes-metadata-' . ($isList ? 'list' : 'table') . '-container">' .
                '<' . $tag . ' class="' . $this->get_metadata_table_class($args) . ' ' . $class . '">' .
                do_shortcode($string) .
                '</' . $tag . '></div></div>';
        }

        /**
         * Get the CSS classes for the metadata container element.
         *
         * In block themes the block classes (including the 'is-style-*' class) are used;
         * otherwise the default style class is returned.
         *
         * @param array $args Additional parameters.
         *                    - 'className' (string) Block classes.
         * @return string Returns the CSS classes.
         */
        private function get_metadata_table_class(array $args): string{
            return $this->block_theme ? ($args['className'] ?? '') : 'is-style-oes-default';
        }

        /**
         * Get all available taxonomies for this object.
         *
         * @return array All taxonomies.
         */
        public function get_all_taxonomies(): array
        {
            return get_post_type_object($this->post_type)->taxonomies ?? [];
        }

        /** @inheritdoc */
        public function get_index_connected_posts(string $consideredPostType, string $postRelationship = ''): array
        {
            if (!$consideredPostType) {
                return [];
            }

            $connectedPosts = [];

            foreach ($this->fields as $fieldKey => $field) {

                $fieldType = $field['type'] ?? false;

                if ($fieldType !== 'relationship') {
                    continue;
                }

                if (!$field['relationships']) {
                    continue;
                }

                if (!($field['value'] ?? false)) {
                    continue;
                }

                if (!in_array($consideredPostType, $field['relationships'])) {
                    continue;
                }

                $versionPosts = [];
                if ($postRelationship === 'child_version') {

                    if (is_array($field['value'])) {
                        foreach ($field['value'] as $post) {

                            $versionID = get_current_version_id($post->ID ?? $post);
                            if ($versionID) {
                                $versionPosts[] = get_post($versionID);
                            }
                        }
                    }

                } elseif ($postRelationship === 'parent') {

                    foreach ($field['value'] as $post) {
                        $versionID = oes_get_parent_id($post->ID ?? $post);
                        if ($versionID) {
                            $versionPosts[] = get_post($versionID);
                        }
                    }
                } else {
                    $versionPosts = !empty($field['value'] ?? '') ? $field['value'] : [];
                }

                $connectedPosts[$fieldKey] = $versionPosts;
            }

            return $connectedPosts;
        }

        /** @inheritdoc */
        public function get_index_entries_html(array $indexElements, bool $grouped = true): string
        {
            $collectIndexElements = [];
            foreach ($indexElements as $fieldKey => $singleIndex) {
                if($grouped){
                    ksort($singleIndex);
                    $collectIndexElements[] = '<div class="oes-archive-wrapper-header-' . $fieldKey . ' oes-archive-wrapper-header">' .
                        '<h3 class="oes-index-grouped oes-content-table-header">' .
                        $this->fields[$fieldKey]['further_options']['label_translation_' . $this->language] .
                        '</h3>' .
                        '</div>' .
                        implode('', $singleIndex);
                }
                else{
                    foreach ($singleIndex as $singleEntryKey => $singleEntry) {
                        $collectIndexElements[$singleEntryKey] = $singleEntry;
                    }
                }
            }

            ksort($collectIndexElements);
            return '<div class="oes-archive-wrapper">' .
                '<div class="oes-alphabet-container">' .
                implode('', $collectIndexElements) .
                '</div>' .
                '</div>';
        }

        /**
         * Collects data for metadata or archive representation.
         *
         * Supported field key formats:
         *  'taxonomy__{name}'         Terms of this post for a taxonomy.
         *  'parent__{field}'          Field value of the parent (version) post.
         *  'parent_taxonomy__{name}'  Terms of the parent post for a taxonomy.
         *  anything else              A field of this post, taken from $this->fields.
         *
         * @param string $fieldKey The field key.
         * @param string $loop     The loop indicator (for filter).
         * @return array|false|string The field data, false if there is nothing to display,
         *                            or '' if a field exists but its value is empty.
         */
        public function get_meta_or_archive_field_data(string $fieldKey, string $loop = '')
        {
            if (str_starts_with($fieldKey, 'taxonomy__')) {
                $taxonomyKey = substr($fieldKey, 10);

                return $this->get_terms_field_data(
                    $fieldKey,
                    $taxonomyKey,
                    (array)$this->get_all_terms([$taxonomyKey]),
                    $loop
                );
            }

            if ($this->parent_ID && str_starts_with($fieldKey, 'parent__')) {
                return $this->get_parent_field_data($fieldKey, substr($fieldKey, 8), $loop);
            }

            if ($this->parent_ID && str_starts_with($fieldKey, 'parent_taxonomy__')) {
                $taxonomyKey = substr($fieldKey, 17);

                return $this->get_terms_field_data(
                    $fieldKey,
                    $taxonomyKey,
                    (array)oes_get_terms($this->parent_ID, [$taxonomyKey]),
                    $loop
                );
            }

            if (isset($this->fields[$fieldKey]['value'])) {
                return $this->get_own_field_data($fieldKey, $loop);
            }

            return false;
        }

        /**
         * Builds the pseudo field for the terms of a taxonomy.
         *
         * @param string $fieldKey    The original field key (with prefix).
         * @param string $taxonomyKey The taxonomy.
         * @param array  $terms       The terms, keyed by taxonomy.
         * @param string $loop        The loop indicator.
         * @return array|false The field data, or false if there are no terms.
         */
        private function get_terms_field_data(string $fieldKey, string $taxonomyKey, array $terms, string $loop)
        {
            $termList = $terms[$taxonomyKey] ?? [];
            if (empty($termList)) {
                return false;
            }

            $display = implode(', ', (array)$termList);

            return $this->modify_metadata_value([
                'label'         => oes_get_taxonomy_label($taxonomyKey),
                'value-display' => $display,
                'value'         => $display,
                'db_value'      => $termList,
                'key'           => $fieldKey,
                'type'          => $taxonomyKey
            ], $loop);
        }

        /**
         * Builds the pseudo field for a field of the parent post.
         *
         * @param string $fieldKey    The original field key (with prefix).
         * @param string $parentField The field key in the parent post.
         * @param string $loop        The loop indicator.
         * @return array|false The field data, or false if the parent value is empty.
         */
        private function get_parent_field_data(string $fieldKey, string $parentField, string $loop)
        {
            $value = oes_get_field_display_value(
                $parentField,
                $this->parent_ID,
                ['list-class' => 'oes-field-value-list']
            );

            if (empty($value)) {
                return false;
            }

            $parentPostType = oes_get_post_type_param($this->post_type, 'parent');

            return $this->modify_metadata_value([
                'label'           => oes_get_post_type_field_label($parentPostType, $parentField),
                'db_value'        => oes_get_field($parentField, $this->parent_ID),
                'value-display'   => $value,
                'value'           => $value,
                'key'             => $fieldKey,
                'type'            => get_field_object($parentField)['type'] ?? 'unknown',
                'further_options' => [
                    'display_option' => oes_get_post_type_field_option(
                        $parentPostType,
                        $parentField,
                        'display_option',
                        'none'
                    )
                ]
            ], $loop);
        }

        /**
         * Builds the data of a field of this post.
         *
         * @param string $fieldKey The field key (a key of $this->fields).
         * @param string $loop     The loop indicator.
         * @return array|false|string The field data, false if skipped, '' if the value is empty.
         */
        private function get_own_field_data(string $fieldKey, string $loop)
        {
            $field = apply_filters('oes/theme_get_metadata-' . $fieldKey, $this->fields[$fieldKey], $loop);

            $field = $this->modify_metadata_value($field, $loop);

            if (!empty($field['skip'])) {
                return false;
            }

            if (empty($field['value']) || empty($field['value-display'])) {
                return '';
            }

            $value = is_string($field['value-display'])
                ? $field['value-display']
                : (is_string($field['value']) ? 'Value Display missing' : $field['value']);

            $label = $field['further_options']['label_translation_' . oes_normalize_language()]
                ?? ($field['label'] ?? 'Label missing');

            return [
                'label'         => $label,
                'value-display' => $value,
                'value'         => $value,
                'db_value'      => $field['value'],
                'key'           => $fieldKey,
                'type'          => 'field'
            ];
        }

        /**
         * Get all other versions of an article.
         *
         * @return array Return array with post ids.
         */
        public function get_all_versions(array $postStatus = []): array
        {

            if(!$this->parent_ID) {
                return [];
            }

            $versionIDs = get_all_version_ids($this->parent_ID);
            if (!is_array($versionIDs)) {
                return [];
            }

            $versions = [];
            foreach ($versionIDs as $postID) {

                $postID = (int)$postID;

                if ($postID === (int)$this->object_ID) {
                    continue;
                }

                if ($postStatus && !in_array(get_post_status($postID), $postStatus, true)) {
                    continue;
                }

                $versions[] = [
                    'id'        => $postID,
                    'version'   => oes_get_field('field_oes_post_version', $postID),
                    'permalink' => get_permalink($postID),
                ];
            }

            return $versions;
        }

        /**
         * Get HTML representation of tags.
         *
         * @param array $taxonomies All taxonomies or false if all taxonomies are to be considered.
         * @param array $args Additional parameters.
         * @return string Return the HTML representation of tags.
         */
        public function get_html_terms(array $taxonomies = [], array $args = []): string
        {
            $objectID = !empty($args['parent']) ? $this->parent_ID : $this->object_ID;
            if (!$objectID) {
                return '';
            }

            $showHeader = empty($args['exclude-toc-header']);
            $level = $args['level'] ?? 2;

            $html = '';
            foreach ((array)oes_get_terms($objectID, $taxonomies) as $taxonomyKey => $terms) {
                if (empty($terms)) {
                    continue;
                }

                if ($showHeader) {
                    $html .= $this->generate_table_of_contents_header(
                        $args['header'] ?? oes_get_taxonomy_label($taxonomyKey),
                        $level,
                        ['add-to-toc' => false]
                    );
                }

                $html .= implode('', (array)$terms);
            }

            return $html;
        }

        /**
         * Get all terms connected to this post.
         *
         * @param array $taxonomies Filter for specific taxonomies.
         * @param array $args Additional arguments.
         * @return array Return array of terms.
         */
        public function get_all_terms(array $taxonomies = [], array $args = []): array
        {
            return oes_get_terms($this->object_ID, $taxonomies);
        }

        /**
         * Get all parent posts.
         *
         * @param bool $recursive Include recursive all parents of parents. Default is true.
         * @return array Return array of parent posts as WP_Post objects.
         */
        public function get_parents(bool $recursive = true): array
        {
            $parents = [];
            $seen = [(int)$this->object_ID => true];
            $childID = $this->object_ID;

            while ($parent = get_post_parent($childID)) {

                if (isset($seen[$parent->ID])) {
                    break;
                }
                $seen[$parent->ID] = true;

                $parents[] = $parent;

                if (!$recursive) {
                    break;
                }

                $childID = $parent->ID;
            }

            return $parents;
        }

        /**
         * Get all children posts.
         *
         * @param bool $recursive Include recursive all children of children. Default is true.
         * @param array $args Additional arguments for get_posts call.
         * @return array Return array of children posts as WP_Post objects .
         */
        public function get_children(bool $recursive = true, array $args = []): array
        {
            return $this->get_children_recursive($this->object_ID, $recursive, $args);
        }

        /**
         * Get all children posts recursively.
         *
         * @param int $objectID The post ID to be considered for children.
         * @param bool $recursive Include recursive all children of children. Default is true.
         * @param array $args Additional arguments for get_posts call.
         * @return array Return array of children posts as WP_Post objects .
         */
        public function get_children_recursive(int $objectID, bool $recursive = true, array $args = []): array
        {
            $args = array_merge([
                'numberposts' => -1,
                'post_status' => 'publish',
                'post_type' => get_post($this->object_ID)->post_type,
                'post_parent' => $objectID],
                $args
            );

            $allChildren = get_posts($args);

            if(!$allChildren || !$recursive) {
                return $allChildren;
            }

            foreach ($allChildren as $child) {
                $grandChildren = $this->get_children_recursive($child->ID);
                if ($grandChildren) {
                    $allChildren = array_merge($allChildren, $grandChildren);
                }
            }

            return $allChildren;
        }

        /** @inheritdoc */
        public function get_breadcrumbs_html(array $args = []): string
        {
            $archiveLabel = oes_get_post_type_label($this->post_type);

            $header = '';
            if(isset($args['header']) && $args['header']){
                $headerText = is_string($args['header']) ? $args['header'] : $archiveLabel;
                $header = '<div class="oes-breadcrumbs-header">' .
                    $this->generate_table_of_contents_header(
                        $headerText,
                        $args['level'] ?? 2,
                        ['add-to-toc' => false]) .
                    '</div>';
            }

            return '<div class="oes-sidebar-wrapper">' .
                $header .
                '<div class="oes-breadcrumbs-container">' .
                '<ul class="' . ($args['list-class'] ?? 'oes-breadcrumbs-list') . '">' .
                '<li>' .
                '<a href="' . oes_get_archive_link($this->post_type) . '">' .
                '<span class="oes-breadcrumbs-back-to-archive" >' .
                $this->get_theme_label('archive__link_back', 'See all') .
                '</span>' .
                $archiveLabel .
                '</a>' .
                '</li>' .
                '</ul>' .
                '</div>' .
                '</div>';
        }

        /**
         * @deprecated 3.1.0 Use blocks instead.
         */
        public function get_cover_info_HTML(array $args = []): string
        {
            _deprecated_function(__METHOD__, '3.1.0', 'Blocks');
            return '';
        }
    }
}