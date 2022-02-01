<?php
/**
 * Sheet Controller
 */

namespace FDSUS\Controller;

use FDSUS\Id;
use FDSUS\Lib\Dls\Notice;
use FDSUS\Model\Settings;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\Signup as SignupModel;
use FDSUS\Model\Task as TaskModel;
use WP_Post;
use WP_Query;

class Sheet extends PostTypeBase
{
    public $bodyClasses = array('');

    public function __construct()
    {
        $this->postType = SheetModel::POST_TYPE;

        add_action('init', array(&$this, 'addPostType'), 0);
        add_filter('posts_join', array(&$this, 'modifyCollectionJoin'), 10, 2);
        add_action('posts_where', array(&$this, 'modifyCollectionWhere'), 10, 2);
        add_filter('the_content', array(&$this, 'modifyTheContent'));
        add_action('wp', array(&$this, 'maybeAddSheetNotices'), 0);

        parent::__construct();
    }

    /**
     * Add custom post type
     */
    public function addPostType()
    {
        $args = array(
            'labels' => $this->getPostTypeLabels(
                SheetModel::NAME_SINGULAR, SheetModel::NAME_PLURAL, Id::PREFIX
            ),
            'hierarchical'        => false,
            'supports'            => array(
                'title',
                'editor',
                'revisions',
                'author'
            ),
            'public'              => true,
            'show_ui'             => true,
            'show_in_menu'        => true,
            'show_in_nav_menus'   => true,
            'publicly_queryable'  => true,
            'exclude_from_search' => false,
            'has_archive'         => SheetModel::getBaseSlug(),
            'query_var'           => true,
            'can_export'          => true,
            'rewrite'             => array('slug' => SheetModel::getBaseSlug()),
            'capability_type'     => SheetModel::POST_TYPE,
            'capabilities'        => $this->getAddCapsArray(SheetModel::POST_TYPE),
        );
        register_post_type(SheetModel::POST_TYPE, $args);
    }

    /**
     * Modify collection join
     *
     * @param string   $join    String containing joins
     * @param WP_Query $wpQuery Object
     *
     * @return string
     */
    public function modifyCollectionJoin($join, $wpQuery)
    {
        if (is_admin() || is_single()
            || empty($wpQuery->query['post_type'])
            || $wpQuery->query['post_type'] !== SheetModel::POST_TYPE
        ) {
            return $join;
        }

        global $wpdb;

        // Add in fields to ignore sheet dates in past if not using task date
        if (Id::isPro()) {
            $join .= " LEFT JOIN {$wpdb->postmeta} use_task_dates ON use_task_dates.post_id = {$wpdb->posts}.ID AND use_task_dates.meta_key = 'dlssus_use_task_dates'";
        }
        $join .= "LEFT JOIN {$wpdb->postmeta} sheet_date ON sheet_date.post_id = {$wpdb->posts}.ID AND sheet_date.meta_key = 'dlssus_date'";

        return $join;
    }

    /**
     * Modify collection where
     *
     * @param string   $where
     * @param WP_Query $wpQuery Object
     *
     * @return string
     */
    public function modifyCollectionWhere($where, $wpQuery)
    {
        if (is_admin() || is_single()
            || empty($wpQuery->query['post_type'])
            || $wpQuery->query['post_type'] !== SheetModel::POST_TYPE
        ) {
            return $where;
        }

        // Ignore sheet dates in past if not using task date
        $where .= "AND IF (
            sheet_date.meta_value IS NOT NULL 
            AND sheet_date.meta_value <> ''
            AND sheet_date.meta_value < '" . current_time('Ymd') . "'
            " . (Id::isPro() ? "AND (use_task_dates.meta_value <> 'true' OR use_task_dates.meta_value IS NULL)" : '') . "
        , FALSE, TRUE)";

        return $where;
    }

    /**
     * Modify the content
     *
     * @param $content
     *
     * @return string
     */
    function modifyTheContent($content)
    {
        $before = '';
        $after = '';

        if (is_singular() && is_main_query() && get_post_type() === SheetModel::POST_TYPE) {
            // Before
            ob_start();
            fdsus_the_signup_form_response();
            if (dlssus_has_sheet_date() && empty($_GET['task_id'])): ?>
                <p class="dls-sus-sheet-date">
                    <?php _e('Date'); ?>:
                    <?php echo dlssus_field('date'); ?>
                </p>
            <?php endif;
            $before = ob_get_clean();

            // After
            ob_start();
            dlssus_get_template_part('content');
            $after = ob_get_clean();

            // Hide normal sheet page content if displaying signup
            if (!empty($_GET['task_id'])) {
                $content = '';
            }
        }
        return $before . $content . $after;
    }

    /**
     * Maybe add sheet notices
     *
     * @return void
     * @global WP_Post $post
     */
    public function maybeAddSheetNotices()
    {
        // Skip if not a sheet post type and doesn't have a shortcode
        if ((get_post_type() != SheetModel::POST_TYPE || !is_singular() || !is_main_query())
            && !has_shortcode(get_the_content(), 'sign_up_sheet')
        ) {
            return;
        }

        // Successful Sign-up
        if (isset($_GET['action']) && $_GET['action'] === 'signup'
            && isset($_GET['status']) && $_GET['status'] === 'success'
            && !empty($_GET['tasks'])
        ) {
            // Check nonce
            if (empty($_GET['_susnonce']) || !wp_verify_nonce($_GET['_susnonce'], 'signup-success-' . $_GET['signups'] . '-tasks-' . $_GET['tasks'])) {
                return;
            }

            $signupIds = explode(',', $_GET['signups']);
            $taskIds = explode(',', $_GET['tasks']);
            foreach ($signupIds as $key => $signupId) {
                $signup = Settings::isReceiptEnabled() ? new SignupModel($signupId) : false;

                $task = new TaskModel($taskIds[$key]);
                if (!$task->isValid()) {
                    continue;
                }

                $this->addBodyClasses('dlssus_signup-success');

                $successMsg = sprintf(
                /* translators: %s is replaced with the task title */
                    __('You have been signed up for <em>%s</em>!', 'fdsus'),
                    wp_kses_post($task->post_title)
                );

                /**
                 * Filters the Sign-up Form success notice content.
                 * May display as one or more on a page depending on how may tasks are signed up for
                 *
                 * @param string            $successMsg The content that will be displayed in the notice
                 * @param TaskModel         $task       Task object that was signed up for
                 * @param SignupModel|false $signup     Signup object (optional)
                 *
                 * @since 2.1.5.3
                 */
                $successMsg = apply_filters('fdsus_signup_success_message', $successMsg, $task, $signup);

                Notice::add(
                    'success',
                    $successMsg,
                    false,
                    Id::PREFIX . '-signup-success'
                );
            }
        }
    }
}