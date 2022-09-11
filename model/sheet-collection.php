<?php
/**
 * Signup Collection
 */

namespace FDSUS\Model;

use FDSUS\Id;
use FDSUS\Model\Sheet as SheetModel;
use WP_Post;
use WP_Query;

if (Id::isPro()) {
    class SheetCollectionParent extends Pro\SheetCollection {}
} else {
    class SheetCollectionParent extends Base {}
}

class SheetCollection extends SheetCollectionParent
{
    /** @var SheetModel[] */
    public $posts = array();

    /** @var string  */
    public $sortMetaKey = '';

    /** @var string  */
    public $sortDir = 'DESC';

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->sortMetaKey = (intval(get_option('dls_sus_sheet_order')) === 0) ? 'dlssus_end_date' : 'ID';

        parent::__construct();

        return $this;
    }

    /**
     * Get
     *
     * @param array  $args for get_posts()
     *
     * @return SheetModel[]
     */
    public function get($args = array())
    {
        $defaults = array(
            'posts_per_page'   => -1,
            'post_type'        => SheetModel::POST_TYPE,
            'post_status'      => 'publish',
            'order'            => 'DESC',
            'suppress_filters' => false
        );

        $args = wp_parse_args($args, $defaults);
        $this->init($args);

        return $this->posts;
    }

    /**
     * Get posts
     *
     * @param array $args for get_posts()
     *
     * @return array|void
     */
    private function init($args)
    {
        $query = new WP_Query();
        $this->posts = $query->query($args);
        $this->convertToCustomObjects();
        usort($this->posts, array($this, 'sortSheets'));
    }

    /**
     * Convert standard WP_Post to custom object
     */
    public function convertToCustomObjects()
    {
        /**
         * @var int     $key
         * @var WP_Post $post
         */
        foreach ($this->posts as $key => $post) {
            $this->posts[$key] = new SheetModel($post);
        }
    }

    /**
     * Sort sheets by key
     */
    public function sortSheets($a, $b)
    {
        $t1 = strtotime(is_array($a) ? $a[$this->sortMetaKey] : $a->{$this->sortMetaKey});
        $t2 = strtotime(is_array($b) ? $b[$this->sortMetaKey] : $b->{$this->sortMetaKey});
        if ($t1 == $t2) {
            return 0;
        }
        return (strtoupper($this->sortDir) == 'ASC' ? ($t1 < $t2) : ($t1 > $t2)) ? -1 : 1;
    }
}
