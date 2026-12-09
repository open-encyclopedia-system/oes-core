<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (!class_exists('OES_Term', false)) {

    /**
     * Class OES_Term
     *
     * This class prepares a taxonomy term for display in the frontend theme.
     */
    class OES_Term extends OES_Object
    {
        /* @oesLegacy Methods for classic themes live in this trait. */
        use OES_Term_Classic_Behavior;

        /** @var string $taxonomy The taxonomy. */
        public string $taxonomy = '';

        /** @var string $taxonomy_label The taxonomy label. */
        public string $taxonomy_label = '';

        /** @inheritdoc */
        public function set_parameters(): void
        {
            $this->language = $this->get_language();
            $this->set_title();

            $term = get_term($this->object_ID);
            if (!$term instanceof \WP_Term) {
                return;
            }

            $this->taxonomy = $term->taxonomy;
            $this->taxonomy_label = oes_get_taxonomy_label($this->taxonomy);
            $this->set_part_of_index_pages();
            $this->theme_labels = array_merge(
                oes_get_theme_labels(),
                (array)oes_get_taxonomy_param($this->taxonomy, 'theme_labels')
            );
        }

        /** @inheritdoc */
        public function set_title(): void
        {
            $this->title = oes_get_display_title(get_term($this->object_ID));
        }

        /** @inheritdoc */
        public function get_index_connected_posts($consideredPostType, $postRelationship): array
        {
            if (!$consideredPostType) {
                return [[]];
            }

            $collectedPosts = get_posts([
                'post_type'   => $consideredPostType,
                'numberposts' => -1,
                'post_status' => 'any',
                'tax_query'   => [[
                    'taxonomy'         => $this->taxonomy,
                    'field'            => 'term_id',
                    'terms'            => $this->object_ID,
                    'include_children' => false
                ]]
            ]);

            $connectedPosts = match ($postRelationship) {
                'child_version' => $this->map_to_related_posts(
                    $collectedPosts,
                    '\OES\Versioning\get_current_version_id'
                ),
                'parent' => $this->map_to_related_posts(
                    $collectedPosts,
                    '\OES\Versioning\get_parent_id'
                ),
                default => $collectedPosts,
            };

            return [$connectedPosts];
        }

        /**
         * Replaces each post by a related post, determined by a callback returning its ID.
         * Posts without a related post are skipped.
         *
         * @param \WP_Post[] $posts       The posts to map.
         * @param callable   $getRelatedID Callback receiving a post ID and returning the related post ID or a falsy value.
         * @return \WP_Post[] The related posts.
         */
        private function map_to_related_posts(array $posts, callable $getRelatedID): array
        {
            $related = [];
            foreach ($posts as $post) {
                $relatedID = $getRelatedID($post->ID);
                if (!$relatedID) {
                    continue;
                }

                $relatedPost = get_post($relatedID);
                if ($relatedPost) {
                    $related[] = $relatedPost;
                }
            }

            return $related;
        }

        /** @inheritdoc */
        public function get_breadcrumbs_html(array $args = []): string
        {
            $link = '';
            $name = '';

            $taxonomyObject = get_taxonomy($this->taxonomy);
            if ($taxonomyObject) {
                $name = oes_get_taxonomy_label($this->taxonomy);
                $slug = is_array($taxonomyObject->rewrite) && !empty($taxonomyObject->rewrite['slug'])
                    ? $taxonomyObject->rewrite['slug']
                    : $this->taxonomy;
                $link = trailingslashit(get_site_url()) . $slug . '/';
            }

            $header = !empty($args['header'])
                ? '<div class="oes-breadcrumbs-header">' . esc_html($name) . '</div>'
                : '';

            return '<div class="oes-sidebar-wrapper">' .
                $header .
                '<div class="oes-breadcrumbs-container">' .
                '<ul class="oes-breadcrumbs-list">' .
                '<li>' .
                '<a href="' . $link . '">' .
                '<span class="oes-breadcrumbs-back-to-archive" >' .
                $this->get_theme_label('archive__link_back', 'See all') .
                '</span>' .
                $name .
                '</a>' .
                '</li>' .
                '</ul>' .
                '</div>' .
                '</div>';
        }
    }
}