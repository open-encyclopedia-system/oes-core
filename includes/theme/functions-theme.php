<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly


/**
 * Add favicon inside <head></head> on page.
 *
 * @param string $href A string containing the link to the image which is to be used as favicon.
 * @param string $imgSize The image size. Recommended size is 16x16 px.
 * @return void
 */
function oes_theme_add_favicon(string $href, string $imgSize = "16x16"): void
{
    add_action('wp_head', function () use ($href, $imgSize) {
        ?>
        <link rel="icon" href="<?php echo $href; ?>" size="<?php echo $imgSize; ?>">
        <?php
    });
}


/**
 * Add search to top navigation menu at end
 *
 * @param string $label The navigation item label.
 * @param array $args Additional parameters.
 * @return string Return the modified HTML list item.
 */
function oes_theme_add_search_to_navigation(string $label = '', array $args = []): string
{
    return '<li id="menu-item-oes-search" class="menu-item">' .
        '<a id="oes-search" href="javascript:void(0)"' .
        (isset($args['class']) ? (' class="' . $args['class'] . '"') : '') .
        '>' . ($label ?? __('Search', 'oes')) . '</a>' .
        '</li>';
}


/**
 * Get the current url.
 *
 * @param bool $parameters Indicates if parameter should be included
 * @return string Return current url.
 */
function oes_get_current_url(bool $parameters = true): string
{
    $uri = $parameters ?
        $_SERVER["REQUEST_URI"] :
        parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);

    return (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") .
        "://$_SERVER[HTTP_HOST]$uri";
}


/**
 * Check if parameter from url has certain value.
 *
 * @param string $key The parameter key.
 * @param string $param The parameter value for comparison.
 * @return bool Return false if parameter value differs from set parameter.
 */
function oes_is_url_param(string $key = '', string $param = ''): bool
{
    return oes_get_url_param($key) === $param;
}


/**
 * Get parameter from url.
 *
 * @param string $key The parameter key.
 * @return false|mixed|string Return value of parameter or false if not existing.
 */
function oes_get_url_param(string $key = '')
{

    if (empty($key)) {
        return false;
    } elseif (isset($_GET[$key])) {
        return $_GET[$key];
    } else {
        $query = [];
        $url = parse_url($_SERVER['HTTP_REFERER'] ?? '');
        if (isset($url['query']) && !empty($url['query'])) parse_str($url['query'], $query);
        return $query[$key] ?? false;
    }
}


/**
 * Get HTML representation of result navigation.
 * former: oes_theme_add_result_navigation
 *
 * @param array $args Additional arguments. Valid parameters are:
 *  include-position    : Include position itself. Default is true.
 *  include-back        : Include link to get back to the results. Default is true.
 *  back-text           : Text for back link. Default is 'Back to results'.
 *  separator           : Include separator between current position and overall result count. Default is ' / '.
 *  class               : CSS class for container element.
 *
 * @return string Return HTML representation of result navigation.
 */
function oes_theme_get_result_navigation_html(array $args = []): string
{

    /* merge with defaults */
    $args = array_merge([
        'include-position' => true,
        'include-back' => true,
        'back-text' => 'Back to results',
        'separator' => ' / ',
        'class' => 'oes-result-navigation'
    ], $args);

    $position = ($args['include-position'] ?
        ('<span class="oes-result-navigation-position">' .
            '<span class="oes-result-navigation-position-first"></span>' . $args['separator'] .
            '<span class="oes-result-navigation-position-last"></span></span>') :
        '');

    $backText = '';
    if ($args['include-back'])
        $backText = '<a class="oes-result-navigation-back" title="Back to Results">' . $args['back-text'] . '</a>';


    return '<div class="' . $args['class'] . '">' .
        '<a class="oes-result-navigation-previous disabled" title="Previous Result"></a>' .
        $position .
        '<a class="oes-result-navigation-next disabled" title="Next Result"></a>' .
        $backText .
        '</div>';
}


/**
 * Render as details block.
 *
 * @param string $trigger The trigger string.
 * @param string $content The content string.
 * @param string $id Additional anchor id for details tag.
 * @return string Return the details block.
 */
function oes_get_details_block(string $trigger, string $content, string $id = ''): string
{
    return '<details class="wp-block-details"' . (empty($id) ? '' : ' id="' . $id . '"') . '>' .
        '<summary>' . $trigger . '</summary>' .
        $content .
        '</details>';
}


/**
 * Get the HTML representation of theme label.
 *
 * @param array $args Shortcode attributes.
 *
 * @return string Return the html string representing the theme label.
 */
function oes_theme_label_html(array $args): string
{
    $args = array_merge([
        'label' => false,
        'default' => '',
        'class' => false,
        'wrapper-class' => ''
    ], $args);

    global $oes_language;
    $label = '';
    $language = (empty($oes_language) || $oes_language === 'all') ? 'language0' : $oes_language;
    if ($args['label']) $label = oes_get_label($args['label'], $args['default'], $language);

    return $args['class'] ?
        sprintf('<div class="%s"><div class="%s">%s</div></div>',
            $args['wrapper-class'],
            $args['class'],
            $label
        ) :
        $label;
}


/**
 * Get the HTML representation of a language label.
 *
 * How to escape html entities:
 * <span class="example">
 * &lt;span class=&quot;
 *
 * @param string|array $args Shortcode attributes.
 *
 * @return string Return the html string representing the language label.
 */
function oes_language_label_html($args): string
{
    global $oes_language;
    if (is_string($args)) $args = [];
    return html_entity_decode($args[$oes_language] ?? ($args['default'] ?? ''));
}


/**
 * Get the HTML representation of the language switch.
 *
 * @param string|array $args Shortcode attributes.
 *
 * @return string Return the html string representing the language switch.
 */
function oes_language_switch_html($args): string
{
    if(oes_is_theme_editor()){
        return '';
    }
    $languageSwitch = oes_get_language_switch();
    return $languageSwitch ? $languageSwitch->html($args['className'] ?? 'is-style-oes-default') : '';
}


/**
 * Get language switch.
 *
 * @return mixed Return language switch.
 */
function oes_get_language_switch()
{
    global $oes_language_switch;
    if (empty($oes_language_switch)) {
        $name = oes_get_application_name();
        $languageSwitchClass = $name . '_Language_Switch';
        $oes_language_switch = class_exists($languageSwitchClass, false) ?
            new $languageSwitchClass() :
            new \OES\Navigation\Language_Switch();
    }
    return $oes_language_switch;
}


/**
 * Get the HTML representation of table of content of an OES object.
 *
 * @param array $args Shortcode attributes.
 *
 * @return string Return the html string representing the table of contents.
 */
function oes_table_of_contents_html(array $args): string
{
    $args = array_merge(['class' => ''], $args);
    global $oes_post;
    if (!empty($oes_post) && !empty($oes_post->table_of_contents)) {
        $header = isset($args['header']) ?
            $oes_post->generate_table_of_contents_header(
                $args['header'],
                $args['level'] ?? 2,
                ['add-to-toc' => false]) :
            '';
        return '<div class="' . $args['class'] . '">' .
            $header .
            $oes_post->get_html_table_of_contents(['toc-header-exclude' => true]) .
            '</div>';
    }
    return '';
}


/**
 * Get the HTML representation of breadcrumbs of an OES object.
 *
 * @param array $args Shortcode attributes.
 *
 * @return string Return the html string representing breadcrumbs.
 */
function oes_breadcrumbs_html(array $args): string
{
    global $oes_post;
    $args = array_merge(['header' => ($args['header'] ?? false)], $args);
    if (!empty($oes_post)) return $oes_post->get_breadcrumbs_html($args);
    return '';
}


/**
 * Get the HTML representation of connected terms.
 *
 * @param array $args Shortcode attributes.
 *
 * @return string Return the html string representing the connected terms.
 */
function oes_post_terms_html(array $args): string
{
    global $oes_post;

    $args['taxonomies'] = (isset($args['taxonomies']) ?
        explode(',', $args['taxonomies']) :
        []);

    $args = array_merge(['class' => 'oes-sidebar-tags', 'header' => ($args['header'] ?? false)], $args);
    if (!empty($oes_post)) {
        $tagString = $oes_post->get_html_terms($args['taxonomies'], $args);
        return (!empty($tagString) ?
            ('<div class="' . $args['class'] . '">' . $tagString . '</div>') :
            '');
    }
    return '';
}


/**
 * Get the HTML representation of a field.
 *
 * @param array $args Shortcode attributes.
 *
 * @return string Return the html string representing the connected terms.
 */
function oes_field_html(array $args): string
{
    return \OES\Field\render($args);
}


/**
 * Get the HTML representation of post reading time.
 *
 * @param array $args Shortcode attributes.
 *
 * @return string Return the html string representing the reading time.
 */
function oes_reading_time_html(array $args): string
{
    $args = array_merge([
        'label' => 'theme_label:general__reading_time',
        'post_id' => get_the_ID(),
        'wpm' => '300',
        'unit' => ' min',
        'class' => 'oes-reading-time',
        'wrapper-class' => 'oes-reading-time-wrapper',
        'tooltip' => true
    ], $args);

    global $oes_language;
    $language = (empty($oes_language) || $oes_language === 'all') ? 'language0' : $oes_language;

    /* get the content */
    $content = get_the_content($args['post_id']);

    /* add time for images */
    $imagesCount = substr_count(strtolower($content), '<img ');

    $content = wp_strip_all_tags($content);
    $wordsCount = count(preg_split('/\s+/', $content));

    $time = $args['wpm'] > 0 ? $wordsCount / $args['wpm'] : 0;

    $minPerImage = 1 / 10;
    if ($imagesCount > 0)
        $time += $imagesCount * $minPerImage;

    /* only display even minutes */
    $cleanTime = ($time < 1) ? '< 1' : ceil($time);

    $tooltip = '';
    if ($args['tooltip']) {
        $tooltip = '<div class="oes-tooltip">' .
            '<span class="oes-tooltip-icon"></span>' .
            '<span class="oes-tooltip-text">' .
            sprintf(__('The reading time is calculated with %s words per minute.', 'oes'), $args['wpm']) . '</span>' .
            '</div>';
    }

    return sprintf('<div class="%s"><div class="%s">%s</div>%s</div>',
        $args['wrapper-class'],
        $args['class'],
        oes_get_label($args['label'], 'Reading Time: ', $language) . $cleanTime . $args['unit'],
        $tooltip
    );
}


/**
 * Get the HTML representation of page print button.
 *
 * @param array $args Shortcode attributes.
 *
 * @return string Return the html string representing the print button.
 */
function oes_print_button_html(array $args = []): string
{
    global $oes_language;
    $printButton = '<a href="javascript:void(0);" onClick="window.print();" ' .
        'class="oes-print-button no-print">' .
        (($args['icon'] ?? true) ? '<span class="dashicons dashicons-printer"></span>' : '') .
        ($args[$oes_language] ?? oes_get_label('button__print')) .
        '</a>';

    return ($args['wrapped'] ?? true) ?
        ('<p>' . $printButton . '</p>') :
        $printButton;
}


/**
 * Calls a method on the global $oes_post object and returns its output as a string.
 *
 * @param array $args {
 *     @type string $method The name of the method to call on the $oes_post object. Required.
 *     @type mixed  $args   Optional argument(s) to pass to the method. Can be any type accepted by the method.
 * }
 * @return string The result of the method call as a string. Returns an empty string on failure or if method is not provided.
 */
function oes_post_method_html(array $args = []): string
{
    $method = $args['method'] ?? false;

    if (!$method) {
        return '';
    }

    global $oes_post;

    if (!$oes_post || !method_exists($oes_post, $method)) {
        return '';
    }

    return isset($args['args'])
        ? $oes_post->$method($args['args'])
        : $oes_post->$method($args);
}


/**
 * Redirect a theme page.
 *
 * @param string $location The path or URL to redirect to.
 * @param bool $safe Indication if safe redirect. Default is false.
 * @param int $status Optional. HTTP response status code to use. Default '302' (Moved Temporarily).
 * @return void
 */
function oes_redirect(string $location, bool $safe = false, int $status = 302): void
{
    if (!$safe) wp_redirect($location, $status);
    elseif (wp_safe_redirect($location, $status)) die();
}


/**
 * Set up language cookie.
 * @return void
 */
function oes_set_language_cookie(): void
{
    if (isset($_GET['oes-language-switch']) || !isset($_COOKIE['oes_language'])) {
        $newValue = $_GET['oes-language-switch'] ?? 'language0';
        if (oes_get_language($newValue))
            if (setcookie('oes_language', $newValue, time() + (30 * DAY_IN_SECONDS), '/')) {
                global $oes_language_switched;
                $oes_language_switched = $newValue;
            }
    }
}

/**
 * @oesDevelopment Add more parameter, convert into block
 *
 * Display breadcrumbs for post.
 *
 * @param array $args
 * @return string
 */
function oes_post_breadcrumbs(array $args = []): string {

    $breadcrumbs[] = oes_get_page_title(['is_link' => ($args['isLink'] ?? true)]);

    $taxonomies = $args['taxonomy'] ?? '';
    if(!empty($taxonomies)){

        global $oes_post;

        $categories = oes_get_terms($oes_post->parent_ID, explode(',', $taxonomies));

        foreach($categories as $category){
            foreach($category as $term){
                $breadcrumbs[] = $term;
            }
        }
    }

    $separator = $args['separator'] ?? '  ›  ';
    return implode($separator, $breadcrumbs);
}

/**
 * Redirect template parts according to language.
 *
 * @param array $parsed_block The block data.
 * @return array Return the modified block data.
 */
function oes_redirect_template_parts(array $parsed_block): array
{
    if ('core/template-part' === $parsed_block['blockName'] &&
            in_array($parsed_block['attrs']['slug'], ['header', 'footer'])) {
        global $oes_language;
        if ($oes_language != 'language0') {
            $parsed_block['attrs']['slug'] .= '_' . $oes_language;
        }
    }
    return $parsed_block;
}

/**
 * Modify the document title.
 *
 * @oesDevelopment: pass this in classes; add document title
 *
 * @param string $title The document title.
 * @return string Return the modified document title.
 */
function oes_document_title(string $title): string
{
    global $oes_post, $oes_term, $oes_archive;

    if (!empty($oes_post) && isset($oes_post->title)) {
        return wp_strip_all_tags($oes_post->title);
    }

    if (!empty($oes_term) && isset($oes_term->title)) {
        return wp_strip_all_tags($oes_term->title);
    }

    if (!empty($oes_archive) && isset($oes_archive['page_title'])) {
        return wp_strip_all_tags($oes_archive['page_title']);
    }

    return wp_strip_all_tags($title);
}

/**
 * Determine whether the current request originates from the block editor.
 *
 * Note: this only detects editor-initiated REST requests. It returns false
 * on the frontend and in regular admin page loads.
 *
 * @return bool True if the current request is a block editor REST request,
 *              false otherwise.
 */
function oes_is_theme_editor(): bool
{
    return defined( 'REST_REQUEST' ) && REST_REQUEST
            && isset( $_GET['context'] ) && 'edit' === $_GET['context'];
}

//TODO
function oes__enqueue_theme_style(string $handler, $prefix = ''): void
{
    $prefix = oes__enqueue_theme_normalize_prefix($prefix);
    wp_enqueue_style($prefix . $handler, get_stylesheet_directory_uri() . '/assets/css/' . $handler. '.css', [], filemtime(get_stylesheet_directory() . '/assets/css/' . $handler . '.css'));
}

function oes__enqueue_theme_script(string $handler, $prefix = ''): void
{
    $prefix = oes__enqueue_theme_normalize_prefix($prefix);
    $minify = oes_minify();
    wp_enqueue_script($prefix . $handler, get_stylesheet_directory_uri() . '/assets/js/' . $handler. $minify. '.js', [], filemtime(get_stylesheet_directory() . '/assets/js/' . $handler. $minify. '.js'), true);
}

function oes__enqueue_theme_normalize_prefix($prefix): string
{
    if(!is_string($prefix)){
        return '';
    }
    elseif(empty($prefix)){
        return strtolower(OES_BASENAME_APPLICATION) . '-';
    }
    return $prefix;
}