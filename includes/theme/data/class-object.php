<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

use function OES\Versioning\get_version_field;

if (!class_exists('OES_Object', false)) {

    /**
     * Class OES_Object
     *
     * This class prepares a WordPress object (posts, pages, terms) for display.
     */
    class OES_Object
    {
        /* @oesLegacy Methods for classic themes live in this trait. */
        use OES_Object_Classic_Behavior;

        /** @var int $object_ID The object id. */
        public int $object_ID = 0;

        /** @var string $title The post title. */
        public string $title = '';

        /** @var string $language The language of the object. This may differ from the currently displayed language. */
        public string $language = '';

        /** @var array $table_of_contents The table of contents header. */
        public array $table_of_contents = [];

        /** @var array $theme_labels The theme label options ("translations" for specific parts in the theme). */
        public array $theme_labels = [];

        /** @var array $part_of_index_pages The object is part of index pages. */
        public array $part_of_index_pages = [];

        /** @var bool $has_theme_subtitle Display the subtitle function in OES standard theme. */
        public bool $has_theme_subtitle = false;

        /** @var string $index_considered_post_type Considered post type for index. */
        public string $index_considered_post_type = '';

        /** @var string $index_display Display index connection as 'list' (default), 'table'. */
        public string $index_display = 'list';

        /** @var string $schema The schema.org type. Default is 'Thing'. */
        public string $schema = 'Thing';

        /** @var string $type The OES type. Default is 'other'. */
        public string $type = 'other';

        /** @var bool Prepare data for a block theme (full site editing theme). @deprecated 3.1.0 use OES_Object_Classic instead. */
        public bool $block_theme = true;

        /** @var bool identifying object as front page */
        public bool $is_frontpage = false;

        /** @var array $archive_data The data which is displayed in the archive. */
        public array $archive_data = [];

        /** @var string|bool $additional_archive_data Additional data to be displayed in the archive. */
        public $additional_archive_data = false;

        /** @var bool Skip the single processing */
        public bool $skip_single_processing = false;

        /**
         * OES_Object constructor.
         *
         * @param int $objectID The object id.
         * @param string $language The object language. Default on empty is global language0.
         * @param array $args Additional arguments.
         */
        public function __construct(int $objectID, string $language = '', array $args = [])
        {
            $this->block_theme = oes_is_block_theme();
            $this->set_object_id($objectID);
            $this->set_skip_parameter($args['skip'] ?? false);
            $this->set_parameters();
            $this->set_additional_parameters($args);
            $this->after_construct();
        }

        /**
         * Set object ID for post or taxonomy.
         *
         * @param int $objectID The object id.
         * @return void
         */
        public function set_object_id(int $objectID): void
        {
            $this->object_ID = $objectID;
        }

        /**
         * Set skip parameter
         *
         * @param bool $skip Skip boolean.
         * @return void
         */
        public function set_skip_parameter(bool $skip): void
        {
            $this->skip_single_processing = $skip;
        }

        /**
         * Set object parameters.
         *
         * @return void
         */
        public function set_parameters(): void
        {
        }

        /**
         * Set additional parameters.
         *
         * @param array $args Additional arguments.
         * @return void
         */
        public function set_additional_parameters(array $args): void
        {
        }

        /**
         * Get object language.
         *
         * @return string Return the object language.
         */
        public function get_language(): string
        {
            return oes_normalize_language();
        }

        /**
         * Get archive data for this object. Archive data should have the syntax ['label', 'value'].
         */
        public function get_archive_data(): array
        {
            return $this->archive_data;
        }

        /**
         * Function executed after class construction.
         *
         * @return void
         */
        public function after_construct(): void
        {
        }

        /**
         * Determines which index pages include this object.
         *
         * @return void
         */
        public function set_part_of_index_pages(): void
        {
            $name = property_exists($this, 'post_type')
                ? $this->post_type
                : (property_exists($this, 'taxonomy') ? $this->taxonomy : '');

            $this->part_of_index_pages = $name === ''
                ? []
                : array_keys(array_filter(
                    oes_get_index_pages(),
                    fn($indexPage) => in_array($name, (array)($indexPage['objects'] ?? []), true)
                ));
        }

        /**
         * Set object title.
         *
         * @return void
         */
        public function set_title(): void
        {
            $this->title = oes_get_display_title($this->object_ID);
        }

        /**
         * Get title of object.
         *
         * @return String Returns the object title.
         */
        public function get_title(): string
        {
            return $this->title;
        }

        /**
         * Get title of object for tab, can be used for e.g. search page.
         *
         * @return String Returns the object title for tab.
         */
        public function get_tab_title(): string
        {
            return $this->title;
        }

        /**
         * Get a theme label by evaluating arguments.
         *
         * @param array $labels The labels.
         * @param string $key The theme label key for theme labels option (as stored in data model).
         * @param string $default The default value for theme label default option.
         * @return string Return the theme label in the page language.
         */
        public function get_label(array $labels, string $key = '', string $default = ''): string
        {
            if (!empty($labels)) {
                return oes_language_label_html($labels);
            } elseif (!empty($key)) {
                return $this->get_theme_label($key, $default);
            }
            return '';
        }

        /**
         * Get a theme label.
         *
         * @param string $key The theme label key.
         * @param string $default The label default.
         * @return string Return the theme label in the page language.
         */
        public function get_theme_label(string $key = '', string $default = ''): string
        {
            global $oes_language;
            return $this->theme_labels[$key][$oes_language] ?? $default;
        }

        /**
         * Generate a table of contents header. Return the title with an anchor indicating the header level.
         *
         * @param string $headerText The header text.
         * @param int $level The header level. Default is 1.
         * @param array $args Additional parameter. Valid parameters are:
         *  'id'                    : The id for the header. Default is false.
         *  'table-header-class'    : The header class. Default is 'oes-content-table-header'.
         *  'add-to-toc'            : If header is to be added to table of contents. Default is true.
         *
         * @return string Returns a string containing header text, header class an anchor for display.
         */
        public function generate_table_of_contents_header(string $headerText, int $level = 2, array $args = []): string
        {
            $id = isset($args['id']) ? strtolower($args['id']) : oes_replace_string_for_anchor(strip_tags($headerText));

            if (!$this->block_theme && ($args['add-to-toc'] ?? true)) {
                $this->add_header_to_table_of_contents($headerText, $id, $level, $args);
            }

            return oes_generate_header_for_table_of_contents(
                $headerText,
                $level,
                ['id' => $id]
            );
        }

        /**
         * Main function to display post type.
         *
         * @param array $args Custom parameters.
         * @return string Return the post content as HTML string.
         */
        public function get_html_main(array $args = []): string
        {
            $contentArray = $this->prepare_html_main($args);
            return do_shortcode(apply_filters('oes/the_content', implode('', $contentArray)));
        }

        /**
         * Prepare HTML content of post.
         *
         * @param array $args Custom parameters.
         * @return array Returns the post content as array.
         */
        public function prepare_html_main(array $args = []): array
        {
            if($this->block_theme) {
                $contentArray = $this->prepare_html_main_block($args);
                $contentArray = $this->modify_content($contentArray);
            }
            else{
                $contentArray = $this->prepare_html_main_classic($args);
                $contentArray = $this->modify_content($contentArray);

                if ($contentArray['100_toc'] ?? false) {
                    $contentArray['100_toc'] = $this->prepare_html_table_of_contents();
                }
            }

            ksort($contentArray);
            return $contentArray;
        }

        /**
         * Prepare HTML content of post for a block theme.
         *
         * @param array $args Custom parameters.
         * @return array Returns the post content as array.
         */
        public function prepare_html_main_block(array $args = []): array
        {
            return ['200_content' => $args['content'] ?? ''];
        }

        /**
         * Modify content data before displaying.
         *
         * @param array $contentArray The content as array by parts.
         * @return array Returns the modified content array.
         */
        public function modify_content(array $contentArray): array
        {
            return $contentArray;
        }

        /**
         * Gets all index posts that are connected to this post.
         *
         * If no post type is given, all post types of the index pages this post
         * belongs to are considered.
         *
         * @param string $consideredPostType The considered post type.
         * @param string $postRelationship Specification for the posts such as 'parent', 'child_version'.
         * @param array $args Additional parameters:
         *                                   'display-header' string|bool 'classic', a custom header text, or false.
         *                                   'level'          int         Header level (default 2).
         *                                   'add-to-toc'     bool        Add the header to the table of contents.
         *                                   'add-number'     bool        Add a number to the header.
         *                                   'language'       string      'all', 'current', 'opposite' or a language key.
         * @return string The HTML representation of the connected posts.
         */
        public function get_index_connections(
            string $consideredPostType = '',
            string $postRelationship = '',
            array  $args = []): string
        {
            $html = !empty($consideredPostType)
                ? $this->get_index_connections_html_for_post_type($consideredPostType, $postRelationship, $args)
                : $this->get_index_connections_html_for_index_pages($postRelationship, $args);

            if ($html === '') {
                return '';
            }

            return $this->get_index_connections_header($args) . $html;
        }

        /**
         * Gets the HTML of the connections for one post type.
         */
        private function get_index_connections_html_for_post_type(
            string $postType,
            string $postRelationship,
            array  $args): string
        {
            $this->index_considered_post_type = $postType;

            $tableData = $this->get_index_connections_table($postType, $postRelationship, $args);

            return (string)$this->get_index_connection_html($tableData, $args);
        }

        /**
         * Gets the HTML of the connections for all post types of the index pages
         * this post belongs to. Each post type is processed once.
         */
        private function get_index_connections_html_for_index_pages(string $postRelationship, array $args): string
        {
            $indexPages = oes_get_index_pages();
            $done = [];
            $html = '';

            foreach ($this->part_of_index_pages as $indexPageKey) {
                foreach ((array)($indexPages[$indexPageKey]['element'] ?? []) as $postType) {
                    if (isset($done[$postType])) {
                        continue;
                    }
                    $done[$postType] = true;

                    $relationship = $postRelationship;
                    if (empty($relationship) && !empty(oes_get_post_type_param($postType, 'version'))) {
                        $relationship = 'child_version';
                    }

                    /* @oesDevelopment What if multiple post types? */
                    $html .= $this->get_index_connections_html_for_post_type($postType, $relationship, $args);
                }
            }

            return $html;
        }

        /**
         * Gets the header of the connections list, or an empty string if none is configured.
         */
        private function get_index_connections_header(array $args): string
        {
            $displayHeader = $args['display-header'] ?? false;
            if (empty($displayHeader)) {
                return '';
            }

            $level = $args['level'] ?? 2;

            if ($displayHeader === 'classic') {
                $headerLabel = $this->get_theme_label('single__toc__index');

                return empty($headerLabel)
                    ? ''
                    : $this->generate_table_of_contents_header($headerLabel, $level, ['add-to-toc' => false]);
            }

            return $this->generate_table_of_contents_header(
                $displayHeader,
                $level,
                [
                    'table-header-class' => 'oes-content-table-header' .
                        (empty($args['add-to-toc'] ?? '') ? '' : ' oes-exclude-heading-from-toc'),
                    'position' => $level,
                    'add-number' => $args['add-number'] ?? false,
                    'add-to-toc' => $args['add-to-toc'] ?? true
                ]
            );
        }

        /**
         * Gets the table data of the index posts that are connected to this post.
         *
         * @param string $postType The considered post type.
         * @param string $relationship Specification for the posts such as 'parent', 'child_version'.
         * @param array $args Additional arguments (see {@see self::get_index_connections()}).
         * @return array The table data of the connected posts, keyed by the connection key.
         */
        public function get_index_connections_table(
            string $postType = '',
            string $relationship = '',
            array  $args = []): array
        {
            $isParentType = (bool)oes_get_post_type_param($postType, 'parent');
            $tableData = [];

            foreach ($this->get_index_connected_posts($postType, $relationship) as $key => $connectedPosts) {

                $rows = [];
                foreach ((array)$connectedPosts as $connectedPost) {
                    $post = $this->get_published_post($connectedPost);
                    if (!$post || !$this->matches_language_filter($post, $args['language'] ?? false)) {
                        continue;
                    }

                    $rows[$post->ID] = $this->get_index_connection_row($post, $key);
                }

                $mergedRows = $isParentType ? $this->merge_rows_by_parent($rows) : [];

                $tableData[$key] = empty($mergedRows) ? $rows : $mergedRows;
            }

            /**
             * Filters the table data with index connection data.
             *
             * @param array $tableData The table data with connected index posts.
             * @param string $postType The considered post type.
             * @param string $relationship Specification for the posts such as 'parent', 'child_version'.
             * @param array $args Additional arguments.
             */
            return apply_filters('oes/post_index_get_index_connections', $tableData, $postType, $relationship, $args);
        }

        /**
         * Resolves a post object or ID to a published post.
         *
         * @param WP_Post|int|string $post
         * @return \WP_Post|null The post, or null if it does not exist or is not published.
         */
        private function get_published_post($post): ?\WP_Post
        {
            if (is_string($post) || is_int($post)) {
                $post = get_post($post);
            }

            return ($post instanceof \WP_Post && $post->post_status === 'publish') ? $post : null;
        }

        /**
         * Checks whether a post matches the requested language.
         *
         * @param \WP_Post $post The post to check.
         * @param string|bool $language 'all', 'current', 'opposite', a language key, or falsy for no filter.
         */
        private function matches_language_filter(\WP_Post $post, $language): bool
        {
            if (!$language || $language === 'all') {
                return true;
            }

            $languageFieldKey = oes_get_post_type_param($post->post_type, 'language');
            if (!$languageFieldKey || $languageFieldKey === 'none') {
                return true;
            }

            $expectedLanguage = match ($language) {
                'current' => $this->language,
                'opposite' => ($this->language == 'language0') ? 'language1' : 'language0',
                default => $language,
            };

            return oes_get_field($languageFieldKey, $post->ID) == $expectedLanguage;
        }

        /**
         * Builds the table row of a connected post.
         *
         * @param \WP_Post $post The connected post.
         * @param int|string $key The connection key.
         */
        private function get_index_connection_row(\WP_Post $post, $key): array
        {
            $row = [
                'id' => $post->ID,
                'title-sort' => oes_get_display_title_sorting($post->ID),
                'title' => sprintf('<a href="%s">%s</a>',
                    esc_url(get_permalink($post->ID)),
                    oes_get_display_title_archive($post->ID)
                ),
                'data' => $this->get_index_connection_post_data($post->ID),
                'key' => $key
            ];

            $parentID = oes_get_parent_id($post->ID);
            if ($parentID) {
                $row['version'] = get_version_field($post->ID) ?? 0;
                $row['parent'] = $parentID;
            }

            return $row;
        }

        /**
         * Merges rows that share a parent into one row.
         *
         * The row with the highest version is kept (the first one on a tie), and its
         * 'versions' list contains links to all versions. Rows without a parent are
         * not part of the result.
         *
         * @param array $rows The rows, as built by {@see self::get_index_connection_row()}.
         * @return array The merged rows, keyed by parent ID.
         */
        private function merge_rows_by_parent(array $rows): array
        {
            $merged = [];

            foreach ($rows as $row) {
                if (!isset($row['parent'])) {
                    continue;
                }

                $parentID = $row['parent'];

                $versions = $merged[$parentID]['data']['versions'] ?? [];
                $versions[$row['id']] = sprintf('<a href="%s">%s</a>',
                    esc_url(get_permalink($row['id'])),
                    esc_html($row['version'])
                );

                if (!isset($merged[$parentID]) ||
                    floatval($merged[$parentID]['version']) < floatval($row['version'])) {
                    $merged[$parentID] = $row;
                }

                $merged[$parentID]['data']['versions'] = $versions;
            }

            return $merged;
        }

        /**
         * Get all connected objects to this object for the considered post type.
         *
         * @param string $consideredPostType The considered post type.
         * @param string $postRelationship Add specification for post such as 'parent', 'child_version'.
         * @return array The connected posts.
         */
        public function get_index_connected_posts(string $consideredPostType, string $postRelationship): array
        {
            return [];
        }

        /**
         * Get additional data for the table representation of the connected index posts.
         *
         * @param mixed $postID The post id
         * @return array Returns the additional data.
         */
        public function get_index_connection_post_data($postID): array
        {
            if ($this->index_display == 'list') {
                $postType = get_post_type($postID);
                $oesPost = class_exists($postType, false) ?
                    new $postType($postID) :
                    new OES_Post($postID, '', ['skip' => true]);
                return $oesPost->get_archive_data();
            } else {
                return [];
            }
        }

        /**
         * Get the HTML representation of the connected index posts.
         *
         * @param array $posts The connected index posts.
         * @param array $args Additional arguments.
         * @return string Returns an HTML representation of the connected index posts.
         */
        public function get_index_connection_html(array $posts, array $args = []): string
        {
            if ($this->index_display == 'table') {
                return $this->get_index_connection_html_table($posts, $args);
            } elseif ($this->index_display == 'list') {
                return $this->get_index_connection_html_list($posts, $args);
            }
            return '';
        }

        /**
         * Gets the HTML representation of the connected index posts for table representation.
         *
         * @param array $posts The connected index posts, as rows grouped by connection key.
         * @param array $args Additional arguments (currently unused).
         * @return string The HTML representation of the connected index posts.
         */
        public function get_index_connection_html_table(array $posts, array $args = []): string
        {
            $html = '';

            foreach ($posts as $key => $rows) {
                $rowsHtml = '';
                foreach ((array)$rows as $row) {
                    $rowsHtml .= '<tr><td>' . $row['title'] . '</td>' . $this->get_index_table_cells($row) . '</tr>';
                }

                if ($rowsHtml === '') {
                    continue;
                }

                $html .= '<div class="oes-index-table-wrapper">' .
                    '<table class="oes-index-table-' . esc_attr($key) . ' oes-index-table oes-simple-table table">' .
                    $rowsHtml .
                    '</table></div>';
            }

            return $html;
        }

        /**
         * Gets the additional table cells of an index row.
         *
         * @param array $row The index entry data.
         * @return string The HTML of the cells.
         */
        private function get_index_table_cells(array $row): string
        {
            $cells = '';
            foreach ((array)($row['data'] ?? []) as $cellKey => $cell) {
                $cells .= '<td>' . ($cellKey === 'versions' ? implode(', ', (array)$cell) : $cell) . '</td>';
            }

            return $cells;
        }

        /**
         * Gets the HTML representation of the connected index posts for list representation.
         *
         * @param array $posts The connected index posts, as rows grouped by connection key.
         * @param array $args Additional arguments:
         *                     'archive_data' bool   Show a preview table in a details block (default true).
         *                     'style'        string Additional class of the preview table.
         *                     'group_fields' bool   Group the entries (default true).
         * @return string The HTML representation of the connected index posts.
         */
        public function get_index_connection_html_list(array $posts, array $args = []): string
        {

            if (empty($posts)) {
                return '';
            }

            $indexElements = [];

            foreach ($posts as $fieldKey => $rows) {
                foreach ((array)$rows as $row) {

                    if(!$this->block_theme){
                        $entry = $this->get_index_connection_entry_html_classic($row, $args);
                    }
                    else{
                        $entry = $this->get_index_connection_entry_html($row, $args);
                    }

                    $sortKey = ($row['title-sort'] ?? $row['title']) . $row['id'];
                    $indexElements[$fieldKey][$sortKey] = $entry;
                }
            }

            return empty($indexElements)
                ? ''
                : $this->get_index_entries_html($indexElements, $args['group_fields'] ?? true);
        }

        /**
         * Gets the HTML of a single entry of the index list.
         *
         * @param array $row The index entry data.
         * @param array $args Additional arguments (see {@see self::get_index_connection_html_list()}).
         * @return string The HTML of the entry.
         */
        private function get_index_connection_entry_html(array $row, array $args): string
        {
            $title = $this->get_index_entry_title($row);

            if (empty($args['archive_data'] ?? true)) {
                $body = $title;
            } else {
                $preview = '<div class="oes-archive-table-wrapper wp-block-group collapse">' .
                    '<div class="oes-details-wrapper-before"></div>' .
                    '<table class="' . esc_attr($args['style'] ?? '') . ' oes-archive-table is-style-oes-default">' .
                    $this->get_index_entry_preview($row) .
                    '</table>' .
                    '<div class="oes-details-wrapper-after"></div>' .
                    '</div>';

                $body = '<div class="wp-block-group">' . oes_get_details_block($title, $preview) . '</div>';
            }

            return '<div class="wp-block-group oes-index-connection-wrapper oes-post-filter-wrapper oes-post-all">' .
                $body .
                '</div>';
        }

        /**
         * Gets the title for an index entry.
         *
         * @param array $row The index entry data.
         * @return string The index entry title (the ID if no title exists).
         */
        public function get_index_entry_title(array $row): string
        {
            return (string)($row['title'] ?? $row['id'] ?? '');
        }

        /**
         * Gets the preview table rows for an index entry.
         *
         * @param array $row The index entry data.
         * @return string The HTML table rows.
         */
        public function get_index_entry_preview(array $row): string
        {
            $html = '';

            foreach ((array)($row['data'] ?? []) as $dataKey => $dataRow) {

                if ($dataKey === 'versions') {
                    if (!empty($dataRow)) {
                        $html .= '<tr><th>' .
                            $this->get_theme_label('archive__table__preview_version', 'Version') .
                            '</th><td>' . implode(', ', (array)$dataRow) . '</td></tr>';
                    }
                    continue;
                }

                $value = is_array($dataRow) ? ($dataRow['value'] ?? '') : '';
                if (!is_string($value) || trim($value) === '') {
                    continue;
                }

                $html .= isset($dataRow['label'])
                    ? '<tr><th>' . $dataRow['label'] . '</th><td>' . $value . '</td></tr>'
                    : '<tr><th colspan="2">' . $value . '</th></tr>';
            }

            return $html;
        }

        /**
         * Gets the list of index entries, sorted by their sort key.
         *
         * @param array $indexElements The index entries, grouped by field key.
         * @param bool $grouped Currently unused.
         * @return string The HTML representation of the index entries.
         */
        public function get_index_entries_html(array $indexElements, bool $grouped = true): string
        {
            $entries = [];
            foreach ($indexElements as $group) {
                foreach ($group as $entryKey => $entry) {
                    $entries[$entryKey] = $entry;
                }
            }

            ksort($entries);

            return '<div class="oes-archive-wrapper">' .
                '<div class="oes-alphabet-container">' .
                implode('', $entries) .
                '</div></div>';
        }

        /**
         * Get HTML representation of breadcrumbs.
         *
         * @param array $args Additional arguments.
         *
         * @return string Return the HTML representation of breadcrumbs.
         */
        public function get_breadcrumbs_html(array $args = []): string
        {
            return '';
        }
    }
}