<?php

namespace SCSEO\Frontend;

use SCSEO\Contracts\Hookable;
use SCSEO\Settings\Settings;

/**
 * Switches off the front-end archive pages WordPress generates for a
 * taxonomy (/category/news/, /supplier-type/dj/ and so on).
 *
 * A public taxonomy gets one archive page per term and an entry in the
 * XML sitemap whether or not anything useful sits behind it. When the
 * posts underneath are private, or there are none, the page is empty
 * and Search Console reports it as a page "found" with nothing on it.
 *
 * A hidden taxonomy's archive answers 404 and the taxonomy is dropped
 * from the sitemap. Two sources decide what is hidden:
 *  - taxonomies ticked in Settings ("taxonomy_archives_hidden"), and
 *  - taxonomies used only by post types that are not public, which can
 *    never list anything and so are always hidden.
 */
final class TaxonomyArchives implements Hookable
{
    public function __construct(private Settings $settings)
    {
    }

    public function register(): void
    {
        \add_action('template_redirect', [$this, 'maybeNotFound'], 0);
        \add_filter('wp_sitemaps_taxonomies', [$this, 'excludeFromSitemap']);
    }

    /**
     * Public taxonomies that can never list anything because none of
     * the post types they belong to is public.
     *
     * @return string[]
     */
    public static function privateOnly(): array
    {
        $names = [];

        foreach (\get_taxonomies(['public' => true], 'objects') as $taxonomy) {
            $hasPublicType = false;

            foreach ((array) $taxonomy->object_type as $postType) {
                $object = \get_post_type_object($postType);

                if ($object && $object->public) {
                    $hasPublicType = true;
                    break;
                }
            }

            if (! $hasPublicType) {
                $names[] = $taxonomy->name;
            }
        }

        return $names;
    }

    /**
     * @return string[]
     */
    public function hidden(): array
    {
        return \array_values(\array_unique(\array_merge(
            (array) $this->settings->get('taxonomy_archives_hidden', []),
            self::privateOnly(),
        )));
    }

    public function maybeNotFound(): void
    {
        if (! \is_category() && ! \is_tag() && ! \is_tax()) {
            return;
        }

        $term = \get_queried_object();

        if (! $term instanceof \WP_Term || ! \in_array($term->taxonomy, $this->hidden(), true)) {
            return;
        }

        global $wp_query;

        $wp_query->set_404();
        \status_header(404);
        \nocache_headers();
    }

    /**
     * @param array<string, \WP_Taxonomy> $taxonomies
     * @return array<string, \WP_Taxonomy>
     */
    public function excludeFromSitemap(array $taxonomies): array
    {
        foreach ($this->hidden() as $name) {
            unset($taxonomies[$name]);
        }

        return $taxonomies;
    }
}
