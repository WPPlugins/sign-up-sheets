<?php
/**
 * Base class for post type controllers
 */

namespace FDSUS\Controller;

class PostTypeBase extends Base
{
    /** @var */
    protected $baseSlug;

    /** @var bool */
    protected $removeBaseSlug = false;

    /** @var string[]  */
    private $bodyClasses = array();

    /** @var string  */
    public $postType = '';

    /**
     * PostTypeBase constructor
     */
    public function __construct()
    {
        if ($this->removeBaseSlug) {
            add_filter('post_type_link', array(&$this, 'removeBaseSlug'), 10, 2);
            add_action('pre_get_posts', array(&$this, 'addPostNamesToMainQuery'));
        }
        if (!empty($this->postType)) {
            add_filter('the_title', array(&$this, 'modifyTheTitle'), 10, 2);
        }
        add_filter('body_class', array(&$this, 'modifyBodyClasses'));
    }

    /**
     * Modify body classes
     * Update the $bodyClasses array within any action prior to body_class and this will include it
     *
     * @param $classes
     *
     * @return string[]
     */
    public function modifyBodyClasses($classes)
    {
        $classes = array_merge($classes, $this->bodyClasses);
        return $classes;
    }

    /**
     * Add body class(es)
     *
     * @param string $newClasses space separated list of classes (ex: "fancy-post something-else-fancy")
     */
    protected function addBodyClasses($newClasses)
    {
        $this->bodyClasses = explode(' ', $newClasses);
    }

    /**
     * Modify the title
     *
     * @param string $title The post title.
     * @param int    $id    The post ID - set as optional to prevent issues with plugins that don't include this normally required paramater
     *
     * @return string
     */
    public function modifyTheTitle($title, $id = 0)
    {
        if (get_post_type($id) !== $this->postType) {
            return $title;
        }

        // Sanitize title
        return wp_kses_post($title);
    }

    /**
     * Get post type labels
     *
     * @param string $singular
     * @param string $plural
     * @param string $domain for translations
     *
     * @return array
     */
    protected function getPostTypeLabels($singular, $plural, $domain)
    {
        return array(
            'name'               => _x($plural, $domain),
            'singular_name'      => _x($singular, $domain),
            'all_items'          => _x('All ' . $plural, $domain),
            'add_new'            => _x('Add New', $domain),
            'add_new_item'       => _x('Add New ' . $singular, $domain),
            'edit_item'          => _x('Edit ' . $singular, $domain),
            'new_item'           => _x('New ' . $singular, $domain),
            'view_item'          => _x('View ' . $singular, $domain),
            'search_items'       => _x('Search ' . $plural, $domain),
            'not_found'          => _x('No ' . $plural . ' found', $domain),
            'not_found_in_trash' => _x('No ' . $plural . ' found in Trash', $domain),
            'parent_item_colon'  => _x('Parent ' . $singular . ' Record:', $domain),
            'menu_name'          => _x($plural, $domain),
        );
    }

    /**
     * Get add caps array
     *
     * @param string $postType
     *
     * @return array
     */
    protected function getAddCapsArray($postType)
    {
        return array(
            'edit_post'              => "edit_{$postType}",
            'read_post'              => "read_{$postType}",
            'delete_post'            => "delete_{$postType}",
            'edit_posts'             => "edit_{$postType}s",
            'edit_others_posts'      => "edit_others_{$postType}s",
            'publish_posts'          => "publish_{$postType}s",
            'read_private_posts'     => "read_private_{$postType}s",
            'delete_posts'           => "delete_{$postType}s",
            'delete_private_posts'   => "delete_private_{$postType}s",
            'delete_published_posts' => "delete_published_{$postType}s",
            'delete_others_posts'    => "delete_others_{$postType}s",
            'edit_private_posts'     => "edit_private_{$postType}s",
            'edit_published_posts'   => "edit_published_{$postType}s",
        );
    }

    /**
     * Remove custom post type base slug from URL
     *
     * @param string   $postLink
     * @param \WP_Post $post
     *
     * @return mixed
     */
    public function removeBaseSlug($postLink, $post)
    {
        if ($this->baseSlug === $post->post_type && 'publish' === $post->post_status) {
            $postLink = str_replace('/' . $post->post_type . '/', '/', $postLink);
        }
        return $postLink;
    }

    /**
     * Add custom post type names to Main Query (for removing base slug in URL)
     *
     * @param \WP_Query $query
     */
    public function addPostNamesToMainQuery(\WP_Query $query)
    {
        // Bail if this is not the main query.
        if (!$query->is_main_query()) {
            return;
        }
        // Bail if this query doesn't match our very specific rewrite rule.
        if (!isset($query->query['page']) || 2 !== count($query->query)) {
            return;
        }
        // Bail if we're not querying based on the post name.
        if (empty($query->query['name'])) {
            return;
        }

        // Add CPT to the list of post types WP will include when it queries based on the post name.
        $query->set('post_type', array('post', 'page', $this->baseSlug));
    }

}
