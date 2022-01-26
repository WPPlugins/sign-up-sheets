<?php
/*
Plugin Name: Sign-up Sheets
Plugin URI: https://www.fetchdesigns.com/sign-up-sheets-wordpress-plugin/
Description: An online sign-up sheet manager where your users/volunteers can sign up for tasks.
Version: 1.0.14
Author: Fetch Designs
Author URI: https://www.fetchdesigns.com/
Domain Path: /languages/
License: GPL2
*/

/*  Copyright 2021 Fetch Designs

    This program is free software; you can redistribute it and/or modify
    it under the terms of the GNU General Public License, version 2, as 
    published by the Free Software Foundation.

    This program is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with this program; if not, write to the Free Software
    Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
*/

if (!class_exists('DLS_SUS_Data')) require_once 'data.php';
if (!class_exists('DLS_SUS_List_Table')) require_once 'list-table.php';

if (!class_exists('DLS_Sign_Up_Sheet')):

class DLS_Sign_Up_Sheet
{
    
    private $data;
    private $table;
    private $plugin_prefix = 'dls-sus';
    private $admin_settings_slug = 'dls-sus-settings';
    private $email_default_subject = 'Thank you for signing up!';
    private $request_uri; // TODO remove
    public $db_version = '1.0';
    private $wp_roles;
    public $detailed_errors = false;
    public $go_pro = '<div style="float: right; padding: .6em; text-align: center;" id="dls-sus-go-pro"><a class="button-secondary" href="https://www.fetchdesigns.com/sign-up-sheets-wordpress-plugin/" target="_blank">Upgrade to <strong>Sign-up Sheets Pro</strong></a></div>';
    
    public function __construct()
    {
        $this->data = new DLS_SUS_Data();
        
        if (get_option('dls_sus_detailed_errors') === 'true') {
            $this->detailed_errors = true;
            $this->data->detailed_errors = true;
        }

        $plugin = plugin_basename(__FILE__);
        
        $this->request_uri = $_SERVER['REQUEST_URI'] . ((strstr($_SERVER['REQUEST_URI'], '?') === false) ? '?' : '&amp;');

        add_shortcode('sign_up_sheet', array(&$this, 'display_sheet'));
        register_activation_hook(__FILE__, array(&$this, 'activate'));
        register_deactivation_hook( __FILE__, array(&$this, 'deactivate'));

        add_action('admin_head', array(&$this, 'admin_head'));
        if (isset($_GET['page']) && (strpos($_GET['page'], $this->plugin_prefix)) !== false) {
            add_action('admin_footer', array(&$this, 'admin_footer'));
        }
        add_action('wp_enqueue_scripts', array(&$this, 'add_css_and_js_to_frontend'));
        add_action('admin_enqueue_scripts', array(&$this, 'add_scripts_to_admin'));
        add_action('admin_menu', array(&$this, 'admin_menu'));
        add_action('admin_init', array(&$this, 'dup_plugin_check'));
        add_filter("plugin_action_links_$plugin", array(&$this, 'admin_settings_link'));
        add_filter('admin_footer_text', array($this, 'admin_footer_text'), 100);
    }
    
    /**
     * Output the volunteer signup form
     * 
     * @param array $atts attributes from shortcode call
     * @return string
     */
    function display_sheet($atts)
    {
        /** @var string|bool $id */
        /** @var string $list_title */
        extract( shortcode_atts( array(
            'id' => false,
            'list_title' => 'Current Sign-up Sheets',
        ), $atts ) );

        $return = '';
        
        if ($id === false && !empty($_GET['sheet_id'])) $id = $_GET['sheet_id'];
        
        if ($id === false) {
            
            // Display all active
            $return = '<h2>' . wp_kses_post($list_title) . '</h2>';
            $sheets = $this->data->get_sheets(false, true);
            $sheets = array_reverse($sheets);
            if (empty($sheets)) {
                $return .= '<p>' . __('No sheets currently available at this time.', 'fdsus') . '</p>';
            } else {
                $return .= '
                    <table class="dls-sus-sheets" cellspacing="0">
                        <thead>
                            <tr>
                                <th class="column-title">Title</th>
                                <th class="column-date">Date</th>
                                <th class="column-open_spots">Open Spots</th>
                                <th class="column-view_link">&nbsp;</th>
                            </tr>
                        </thead>
                        <tbody>
                        ';
                        foreach ($sheets AS $sheet) {
                            $open_spots = ($this->data->get_sheet_total_spots($sheet->id) - $this->data->get_sheet_signup_count($sheet->id));
                            $return .= '
                                <tr'.(($open_spots === 0) ? ' class="filled"' : '').'>
                                    <td class="column-title"><a href="'.$this->request_uri.'sheet_id='.((int)$sheet->id).'">'.wp_kses_post($sheet->title).'</a></td>
                                    <td class="column-date">'.(($sheet->date == '0000-00-00') ? 'N/A' : date(get_option('date_format'), strtotime($sheet->date))).'</td>
                                    <td class="column-open_spots">'.((int)$open_spots).'</td>
                                    <td class="column-view_link">'.(($open_spots > 0) ? '<a href="'.$this->request_uri.'sheet_id='.((int)$sheet->id).'">View &amp; sign-up &raquo;</a>' : '&#10004; Filled').'</td>
                                </tr>
                            ';
                        }
                        $return .= '
                        </tbody>
                    </table>
                ';
            }
            
        } else {
            
            // Display Individual Sheet
            if (($sheet = $this->data->get_sheet($id)) === false || !empty($sheet->trash)) {
                $return .= '<p>' . __('Sign-up sheet not found.', 'fdsus') . '</p>';
                return $return;
            } else {

                $backlink = sprintf(
                    '<p class="dls-sus-backlink"><a href="%s">%s</a></p>',
                    remove_query_arg(array('sheet_id', 'task_id'), $_SERVER['REQUEST_URI']),
                    __('&laquo; View all', 'fdsus')
                );

                $return .= $backlink . '
                    <div class="dls-sus-sheet">
                        <h2>'.wp_kses_post($sheet->title).'</h2>
                ';

                $submitted = (isset($_POST['mode']) && $_POST['mode'] == 'submitted');
                $err = 0;
                $success = false;
    
                // Process Sign-up Form
                if ($submitted) {
    
                    //Error Handling
                    if (
                        empty($_POST['signup_firstname'])
                        || empty($_POST['signup_lastname'])
                        || empty($_POST['signup_email'])
                        || empty($_POST['signup_phone'])
                        || empty($_POST['spam_check'])
                    ) {
                        $err++;
                        $return .= '<p class="dls-sus error">'.__('Please complete all fields.', 'fdsus').'</p>';
                    } elseif (empty($_POST['spam_check']) || (!empty($_POST['spam_check']) && trim($_POST['spam_check']) != '8')) {
                        $err++;
                        /* translators: %d is replaced with the simple captcha value the user entered */
                        $return .= '<p class="dls-sus error">'.sprintf(__('Oh dear, 7 + 1 does not equal %d. Please try again.', 'fdsus'), $_POST['spam_check']).'</p>';
                    }
                    
                    // Add Signup
                    if (!$err) {
                        try {
                            $this->data->add_signup($_POST, $_GET['task_id']);
                            $success = true;
                            $return .= '<p class="dls-sus updated">'.__('You have been signed up!', 'fdsus').'</p>';
                            if ($this->send_mail($_POST['signup_email'], $_GET['task_id']) === false) $return .= 'ERROR SENDING EMAIL';
                        } catch (DLS_SUS_Data_Exception $e) {
                            $err++;
                            $return .= '<p class="dls-sus error">'.$e->getMessage().'</p>';
                        }
                    }
                    
                }

                // Display Sign-up Form
                if (!$submitted || $err) {
                    if (isset($_GET['task_id'])) {
                        $return .= $this->display_signup_form($_GET['task_id']);
                        return $return;
                    }
                }

                // Sheet Details
                if (!$submitted || $success || $err) {
                    $return .= '
                        '.(($sheet->date && $sheet->date != '0000-00-00') ? '<p>Date: '.date(get_option('date_format'), strtotime($sheet->date)).'</p>' : '' ).'
                        <p>'.wp_kses_post($sheet->details).'</p>
                        <h3>' . __('Sign up below...', 'fdsus') . '</h3>
                    ';

                    // Tasks
                    if (!($tasks = $this->data->get_tasks($sheet->id))) {
                        $return .= '<p>' . __('No tasks were found.', 'fdsus') . '</p>';
                    } else {
                        $return .= '
                            <table class="dls-sus-tasks" cellspacing="0">
                                <thead>
                                    <tr>
                                        <th>' . __('What', 'fdsus') . '</th>
                                        <th>' . __('Available Spots', 'fdsus') . '</th>
                                    </tr>
                                </thead>
                                <tbody>
                                ';
                                foreach ($tasks AS $task) {
                                    $return .= '
                                        <tr>
                                            <td>'.wp_kses_post($task->title).'</td>
                                            <td>
                                            ';

                                            $i=1;
                                            $signups = $this->data->get_signups($task->id);
                                            foreach ($signups AS $signup) {
                                                if ($i != 1) $return .= '<br />';
                                                $return .= '#'.$i.': <em>'.esc_html($signup->firstname).' '.substr(esc_html($signup->lastname), 0, 1).'.</em>';
                                                $i++;
                                            }
                                            for ($i=$i; $i<=$task->qty; $i++) {
                                                if ($i != 1) $return .= '<br />';
                                                $return .= '#'.$i.': <a href="'.$this->request_uri.'task_id='.((int)$task->id).'">Sign up &raquo;</a>';
                                            }

                                            $return .= '
                                            </td>
                                        </tr>
                                    ';
                                }
                                $return .= '
                                </tbody>
                            </table>
                        ';
                    }
                }
                
                $return .= '</div><!-- .dls-sus-sheet -->';
                
            }
        }
        
        return $return;
    }

    /**
     * Display signup form
     *
     * @param int $task_id
     * @return string
     */
    public function display_signup_form($task_id)
    {    
        $task = $this->data->get_task($task_id);
        $return = '
            <h3>' . __('Sign-up below', 'fdsus') . '</h3>
            <p>' . __('You are signing up for...', 'fdsus') . ' <em>'.wp_kses_post($task->title).'</em></p>
            <form name="form1" method="post" action="">
                <p>
                    <label for="signup_firstname">' . __('First Name', 'fdsus') . '</label>
                    <input type="text" id="signup_firstname" name="signup_firstname" value="'.((isset($_POST['signup_firstname'])) ? esc_attr($_POST['signup_firstname']) : '').'" />
                </p>
                <p>
                    <label for="signup_lastname">' . __('Last Name', 'fdsus') . '</label>
                    <input type="text" id="signup_lastname" name="signup_lastname" value="'.((isset($_POST['signup_lastname'])) ? esc_attr($_POST['signup_lastname']) : '').'" />
                </p>
                <p>
                    <label for="signup_email">' . __('E-mail', 'fdsus') . '</label>
                    <input type="text" id="signup_email" name="signup_email" value="'.((isset($_POST['signup_email'])) ? esc_attr($_POST['signup_email']) : '').'" />
                </p>
                <p>
                    <label for="signup_phone">' . __('Phone', 'fdsus') . '</label>
                    <input type="text" id="signup_phone" name="signup_phone" value="'.((isset($_POST['signup_phone'])) ? esc_attr($_POST['signup_phone']) : '').'" />
                </p>
                <p>
                    <label for="spam_check">' . __('Answer the following: 7 + 1 =', 'fdsus') . '</label>
                    <input type="text" id="spam_check" name="spam_check" size="4" value="'.((isset($_POST['spam_check'])) ? esc_attr($_POST['spam_check']) : '').'" />
                </p>
                <p class="submit">
                    <input type="hidden" name="signup_task_id" value="'.((int)$_GET['task_id']).'" />
                    <input type="hidden" name="mode" value="submitted" />
                    <input type="submit" name="Submit" class="button-primary" value="'.esc_attr(__('Sign me up!', 'fdsus')).'" />
                    or <a href="' . esc_url(remove_query_arg(array('task_id'))) . '" class="dls-sus-backlink-from-task">
                        ' . __('&laquo; go back to the Sign-Up Sheet', 'fdsus') . '
                    </a>
                </p>
            </form>
        ';
        $return .= '</div><!-- .dls-sus-sheet -->';
        return $return;
    }
        
    /**
     * Admin Menu
     */
    public function admin_menu()
    {
        add_options_page('Sign-up Sheets Settings', 'Sign-up Sheets', 'manage_options', $this->admin_settings_slug, array(&$this, 'admin_options'));

        // Utility Menu
        add_menu_page('Sign-up Sheets', 'Sign-up Sheets', 'manage_signup_sheets', $this->admin_settings_slug.'_sheets', array(&$this, 'admin_sheet_page'));
        add_submenu_page($this->admin_settings_slug.'_sheets', 'Sign-up Sheets ', 'All Sheets', 'manage_signup_sheets', $this->admin_settings_slug.'_sheets', array(&$this, 'admin_sheet_page'));
        add_submenu_page($this->admin_settings_slug.'_sheets', 'Add New Sheet', 'Add New', 'manage_signup_sheets', $this->admin_settings_slug.'_modify_sheet', array(&$this, 'admin_modify_sheet_page'));
    }

    /**
     * Admin Page: Options/Settings
     */
    function admin_options()
    {
        if (!current_user_can('manage_options') && !current_user_can('manage_signup_sheets'))  {
            wp_die(__( 'You do not have sufficient permissions to access this page.', 'fdsus'));
        }
        
        $options = array(
            'Confirmation E-mail Settings',
            array('Subject', 'dls_sus_email_subject', 'text', '(If blank, defaults to... "'.$this->email_default_subject.'")'),
            array('From E-mail Address', 'dls_sus_email_from', 'text', '(If blank, defaults to WordPress email on file under Settings > General)'),
            array('Display detailed errors', 'dls_sus_detailed_errors', 'checkbox', '(It is recommended to leave this un-checked for production sites)'),
        );
        $hidden_field_name = 'submit_hidden';
        
        echo '
            <div class="wrap dls_sus">
                <div id="icon-dls-sus" class="icon32"><br /></div>
                '.$this->go_pro.'
                <h2>' . __('Sign-up Sheets Settings', 'fdsus') . '</h2>
                <form name="form1" method="post" action="">
                    ';
                    
                    $num_saved = 0;
                    foreach ($options AS $key=>$o) {
                        if (!is_array($o)) {
                            if ($key !== 0) echo '</table>';
                            echo '<h3>'.$o.'</h3>';
                            echo '<table class="form-table">';
                            continue;
                        }
                        if ($key === 0) echo '<table class="form-table">';
                        $opt_label = $o[0];
                        $opt_name = $o[1];
                        $opt_type = $o[2];
                        $opt_note = $o[3];
                        $opt_val = get_option($opt_name);
                            
                        if( isset($_POST[ $hidden_field_name ]) && $_POST[ $hidden_field_name ] == 'Y' ) {
                            $opt_val = $_POST[$opt_name];
                            update_option($opt_name, $opt_val);
                            $num_saved++;
                            if ($num_saved === 1) echo '<div class="updated"><p><strong>'.__('Settings saved.', 'fdsus').'</strong></p></div>';
                        }
                        
                        echo '
                            <tr valign="top">
                                <th scope="row">' . esc_html($opt_label) . '</th>
                                <td>
                                    ';
                                    
                                    switch ($opt_type) {
                                        case 'text':
                                            echo '
                                                <input type="text" name="'.$opt_name.'" value="'.esc_attr($opt_val).'" size="20">
                                            ';
                                            break;
                                        case 'checkbox':
                                            echo '
                                                <input type="checkbox" name="'.$opt_name.'" value="true"'.(($opt_val === 'true') ? ' checked="checked"' : '').' size="20">
                                            ';
                                            break;
                                    }
                                    
                                    echo '
                                    <span class="description">'.$opt_note.'</span>
                                </tr>
                            </tr>
                        ';

                    }
                    
                    echo '
                    </table>
                    <hr />
                    <p class="submit">
                        <input type="hidden" name="'.$hidden_field_name.'" value="Y">
                        <input type="submit" name="Submit" class="button-primary" value="'.esc_attr('Save Changes').'" />
                    </p>

                </form>
            </div><!-- .wrap -->
        ';
    }

    /**
     * Admin Page: Sheets
     */
    function admin_sheet_page()
    {
        if (!current_user_can('manage_options') && !current_user_can('manage_signup_sheets'))  {
            wp_die(__( 'You do not have sufficient permissions to access this page.', 'fdsus'));
        }
        
        $err = false;
        $success = false;
            
        // Remove signup record
        if (isset($_GET['action']) && $_GET['action'] == 'clear') {
            try {
                $result = $this->data->delete_signup($_GET['signup_id']);
                $success = true;
                if ($result > 0) echo '<div class="updated"><p>Spot has been cleared.</p></div>';
            } catch (DLS_SUS_Data_Exception $e) {
                $err = true;
                echo '<div class="error"><p>Error clearing spot (ID #'.esc_attr($_GET['signup_id']).')</p></div>';
            }
        }
        
        // Set Actons
        $trash = (!empty($_GET['action']) && $_GET['action'] == 'trash');
        $untrash = (!empty($_GET['action']) && $_GET['action'] == 'untrash');
        $delete = (!empty($_GET['action']) && $_GET['action'] == 'delete');
        $copy = (!empty($_GET['action']) && $_GET['action'] == 'copy');
        $view_signups = (!empty($_GET['action']) && $_GET['action'] == 'view_signups');
        $edit = (!$trash && !$untrash && !$delete && !$copy && !empty($_GET['sheet_id']));
        
        echo '<div class="wrap dls_sus">';
        echo '<div id="icon-dls-sus" class="icon32"><br /></div>';
        echo $this->go_pro;
        echo ($edit || $view_signups) ? '<h2>Sheet Details</h2>' : '<h2>Sign-up Sheets 
            <a href="?page='.$this->admin_settings_slug.'_modify_sheet" class="add-new-h2">Add New</a>
            <a href="'.plugins_url( './' , __FILE__ ).'export.php" class="add-new-h2">Export All as CSV</a>
            </h2>
        ';
        
        if ($untrash) {
            try {
                $result = $this->data->update_sheet(array('sheet_trash'=>false), $_GET['sheet_id']);
                echo '<div class="updated"><p>Sheet has been restored.</p></div>';
            } catch (DLS_SUS_Data_Exception $e) {
                echo '<div class="error"><p>Error restoring sheet.'. (($this->detailed_errors === true) ? '.. '.print_r(mysql_error(), true) : '').'</p></div>';
            }
        } elseif ($trash) {
            try {
                $result = $this->data->update_sheet(array('sheet_trash'=>true), $_GET['sheet_id']);
                echo '<div class="updated"><p>Sheet has been moved to trash.</p></div>';
            } catch (DLS_SUS_Data_Exception $e) {
                echo '<div class="error"><p>Error moving sheet to trash.'. (($this->detailed_errors === true) ? '.. '.print_r(mysql_error(), true) : '').'</p></div>';
            }
        } elseif ($delete) {
            try {
                $result = $this->data->delete_sheet($_GET['sheet_id']);
                echo '<div class="updated"><p>Sheet has been permanently deleted.</p></div>';
            } catch (DLS_SUS_Data_Exception $e) {
                echo '<div class="error"><p>Error permanently deleting sheet.'. (($this->detailed_errors === true) ? '.. '.print_r(mysql_error(), true) : '').'</p></div>';
            }
        } elseif ($copy) {
            try {
                $new_id = $this->data->copy_sheet($_GET['sheet_id']);
                echo '<div class="updated"><p>Sheet has been copied to new sheet ID #'.$new_id.' (<a href="?page='.$this->admin_settings_slug.'_modify_sheet&amp;sheet_id='.$new_id.'">Edit</a>).</p></div>';
            } catch (DLS_SUS_Data_Exception $e) {
                echo '<div class="error"><p>Error copying sheet.'. (($this->detailed_errors === true) ? '.. '.print_r(mysql_error(), true) : '').'</p></div>';
            }
        }
        
        if ($edit || $view_signups) {
            
            // View Single Sheet
            if (!($sheet = $this->data->get_sheet($_GET['sheet_id']))) {
                echo '<p class="error">No sign-up sheet found.</p>';
            } else {
                echo '
                <h3>'.wp_kses_post($sheet->title).'</h3>
                
                <p>Date: '.(($sheet->date == '0000-00-00') ? 'N/A' : date(get_option('date_format'), strtotime($sheet->date))).'</p>
                
                <p>'.wp_kses_post($sheet->details).'</p>
                
                <h4>Signups</h4>
                ';
        
                // Tasks
                if (!($tasks = $this->data->get_tasks($sheet->id))) {
                    echo '<p>No tasks were found.</p>';
                } else {
                    echo '
                        <table class="wp-list-table widefat" cellspacing="0">
                            <thead>
                                <tr>
                                    <th>What</th>
                                    <th>Name</th>
                                    <th>E-mail</th>
                                    <th>Phone</th>
                                    <th>Reminded *</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            ';
                            foreach ($tasks AS $task) {
                                echo '
                                    <tr>
                                        ';
                                        
                                        $i=1;
                                        $signups = $this->data->get_signups($task->id);
                                        foreach ($signups AS $signup) {
                                            echo '
                                                <tr>
                                                    <td>'.(($i === 1) ? wp_kses_post($task->title) : '' ).'</td>
                                                    <td>#'.$i.': <em>'. esc_html($signup->firstname).' '. esc_html($signup->lastname).'</em></td>
                                                    <td>'.esc_html($signup->email).'</td>
                                                    <td>'.esc_html($signup->phone).'</td>
                                                    <td>&nbsp;</td>
                                                    <td><span class="delete"><a href="?page='.$this->admin_settings_slug.'_sheets&amp;sheet_id='.((int)$_GET['sheet_id']).'&amp;signup_id='.((int)$signup->id).'&amp;action=clear">' . __('Clear Spot', 'fdsus') . '</a></span></td>
                                                </tr>
                                            ';
                                            $i++;
                                        }
                                        // Remaining empty spots
                                        for ($i=$i; $i<=$task->qty; $i++) {
                                            echo '
                                                <tr>
                                                    <td>'.(($i === 1) ? wp_kses_post($task->title) : '' ).'</td>
                                                    <td colspan="5">#'.$i.': (empty)</td>
                                                </tr>
                                            ';
                                        }
                                        
                                        echo '
                                    </tr>
                                ';
                                $last_task_title = $task->title;
                            }
                            echo '
                            </tbody>
                        </table>
                        <p>* Reminders are only available with <a href="https://www.fetchdesigns.com/sign-up-sheets-wordpress-plugin/">Sign-up Sheets Pro</a>.</p>
                    ';
                }
                
            }
            
        } else {
            
            //View All
            $show_trash = (isset($_GET['sheet_status']) && $_GET['sheet_status'] == 'trash');
            $show_all = !$show_trash;
            
            echo '
            <ul class="subsubsub">
                <li class="all"><a href="admin.php?page='.$this->admin_settings_slug.'_sheets"'.(($show_all) ? ' class="current"' : '').'>All <span class="count">('.$this->data->get_sheet_count().')</span></a> |</li>
                <li class="trash"><a href="admin.php?page='.$this->admin_settings_slug.'_sheets&amp;sheet_status=trash"'.(($show_trash) ? ' class="current"' : '').'>Trash <span class="count">('.$this->data->get_sheet_count(true).')</span></a></li>
            </ul>
            <form method="get" action="">
            ';
                    
            // Get and display data
            $this->table = new DLS_SUS_List_Table($show_trash);
            $this->table->prepare_items();
            $this->table->display();
            
            echo '</form><!-- #sheet-filter -->';
        }
        
        echo '</div><!-- .wrap -->';
        
    }

    /**
     * Admin Page: Add a Sheet Page
     */
    function admin_modify_sheet_page()
    {
        if (!current_user_can('manage_options') && !current_user_can('manage_signup_sheets'))  {
            wp_die(__( 'You do not have sufficient permissions to access this page.', 'fdsus'));
        }
        
        // Set mode vars
        $edit = (empty($_GET['sheet_id'])) ? false : true;
        $add = ($edit) ? false : true;
        $submitted = (isset($_POST['mode']) && $_POST['mode'] == 'submitted');
        $err = 0;
        
        // Process form if submitted
        if ($submitted) {
            
            // Sheet
            try {
                
                if ($add) $result = $this->data->add_sheet($_POST);
                else if ($edit) $result = $this->data->update_sheet($_POST, $_GET['sheet_id']);

                // Tasks
                echo '<div class="updated"><p><strong>' . __('Sheet saved.', 'fdsus') . '</strong></p></div>';
                $sheet_id = ($add) ? $this->data->wpdb->insert_id : $_GET['sheet_id'];
                $tasks = (!empty($_GET['sheet_id'])) ? $this->data->get_tasks($_GET['sheet_id']) : array();
                $tasks_to_delete = array();
                $keys_to_process = array();
                foreach ($_POST['task_title'] AS $key => $value) {
                    $keys_to_process[] = $key;
                }

                // Queue for removal: tasks that are no longer in the list
                foreach ($tasks AS $task) {
                    if (!in_array($task->id, $_POST['task_id'])) {
                        $tasks_to_delete[] = $task->id;
                        $signup_count = count($this->data->get_signups($task->id));
                        if ($signup_count > 0) {
                            $err++;
                            if (!empty($err)) {
                                echo '<div class="error"><p><strong>' . sprintf(
                                        /* translators: %1$s is replaced with name of task, %2$d is replaced with the current number of filled spots on that task, %3$s is replaced with either "people" or "person" depending on filled spot count */
                                        __('The task "%1$s" cannot be removed because it has %2$d %3$s signed up.  Please clear all spots first before removing this task.', 'fdsus'),
                                        wp_kses_post($task->title),
                                        $signup_count,
                                        ($signup_count > 1) ? __('people', 'fdsus') : __('person', 'fdsus')
                                    ) . '</strong></p></div>';
                            }
                        }
                    }
                }
                
                if (empty($err)) {
                    $i = 0;
                    foreach ($keys_to_process AS $key) {
                        if (empty($_POST['task_title'][$key])) continue;
                        foreach ($this->data->tables['task']['allowed_fields'] AS $field=>$nothing) {
                            $task_data['task_'.$field] = (isset($_POST['task_' . $field])) ? $_POST['task_'.$field][$key] : '';
                            $task_data['task_position'] = $i;
                        }
                        $task_data['task_sheet_id'] = $sheet_id;
                        if (empty($_POST['task_id'][$key])) {
                            if (($result = $this->data->add_task($task_data, $sheet_id)) === false) {
                                $err++;
                            }
                        } else {
                            if (($result = $this->data->update_task($task_data, $_POST['task_id'][$key])) === false) {
                                $err++;
                            }
                        }
                        $i++;
                    }
                    
                    if (!empty($err)) echo '<div class="error"><p><strong>' . sprintf(
                            /* translators: %1$d is replaced with number of tasks, %2$s is replaced with task or tasks depending on count */
                            __('Error saving %1$d %2$s', 'fdsus'),
                            $err,
                            ($err > 1) ? __('tasks', 'fdsus') : __('task', 'fdsus')
                        ) . '</strong></p></div>';
                    
                    // Delete unused tasks
                    foreach ($tasks_to_delete AS $task_id) {
                        if ($this->data->delete_task($task_id) === false) {
                            echo '<div class="error"><p><strong>'.__('Error removing a task.', 'fdsus').'</strong></p></div>';
                        }
                    }
                }
                
            } catch (DLS_SUS_Data_Exception $e) {
                $err++;
                echo '<div class="error"><p><strong>' . $e->getMessage() . '</strong></p></div>';
            }
            
        }
        
        // Set field values for form
        $fields = (isset($_POST) && !$add) ? $_POST : null;
        if ($edit && empty($err)) {
            // Pull from DB instead
            $sheet_fields = array();
            if ($sheet = $this->data->get_sheet($_GET['sheet_id'])) {
                foreach($sheet AS $k=>$v) $sheet_fields['sheet_'.$k] = $v;
            }
            $task_fields = array();
            if ($tasks = $this->data->get_tasks($_GET['sheet_id'])) {
                foreach ($tasks AS $task) {
                    $task_fields['task_id'][] = $task->id;
                    $task_fields['task_title'][] = $task->title;
                    $task_fields['task_qty'][] = $task->qty;
                }
            }
            $fields = array_merge((array)$sheet_fields, (array)$task_fields);
        }
        
        // Display Form
        echo '<div class="wrap dls_sus">';
        echo '<div id="icon-dls-sus" class="icon32"><br /></div>';
        echo $this->go_pro;
        echo '<h2>'.(($add) ? __('Add', 'fdsus') : __('Edit', 'fdsus')).' ' . __('Sign-up Sheet', 'fdsus') . '</h2>';
        $this->display_sheet_form($fields);
        echo '</div><!-- .wrap -->';
    }
    
    /**
     * Display the form to add/edit a sheet
     * 
     * @param    array   fields to pass into form, if any
     */
    private function display_sheet_form($f=array())
    {
        $count = (isset($f['task_title'])) ? count($f['task_title']) : 3;
        if ($count < 3) $count = 3;

        $f = $this->data->stripslashes_full($f);
        
        echo '
            <form name="add_sheet" id="dls-sus-modify-sheet" method="post" action="">
                <p>
                    <label for="sheet_title">' . __('Title', 'fdsus') . ':</label>
                    <input type="text" id="sheet_title" name="sheet_title" value="'.((isset($f['sheet_title']) ? esc_attr($f['sheet_title']) : '')).'" size="60">
                    
                    <label for="sheet_date">' . __('Date', 'fdsus') . ':</label>
                    <input type="text" id="sheet_date" name="sheet_date" value="'.((!empty($f['sheet_date']) && $f['sheet_date'] != '0000-00-00') ? date(get_option('date_format'), strtotime($f['sheet_date'])) : '').'" size="20" class="dls-sus-datepicker">
                </p>
                <p>
                    <label for="sheet_details">' . __('Details', 'fdsus') . ':</label><br />
                    <textarea id="sheet_details" name="sheet_details" style="width: 100%;" rows="3">'.((isset($f['sheet_details']) ? wp_kses_post($f['sheet_details']) : '')).'</textarea>
                </p>
                <h3>' . __('Tasks', 'fdsus') . '</h3>
                <ul class="tasks">
                ';
                
                for ($i = 0; $i < $count; $i++) {
                    echo '
                        <li id="task-'.$i.'">
                            <input type="text" name="task_title['.$i.']" value="'.((isset($f['task_title'][$i]) ? esc_attr($f['task_title'][$i]) : '')).'" size="20">&nbsp;&nbsp;&nbsp;
                            # of People Needed: <input type="text" name="task_qty['.$i.']" value="'.((isset($f['task_qty'][$i]) ? ((int)$f['task_qty'][$i]) : '')).'" size="5">
                            <input type="hidden" name="task_id['.$i.']" value="'.((isset($f['task_id'][$i]) ? ((int)$f['task_id'][$i]) : '')).'">
                            <a href="#" class="add-task-after">+</a>
                            <a href="#" class="remove-task">-</a>
                        </li>
                    ';
                }
                
                echo '
                </ul>
                <hr />
                <p class="submit">
                    <input type="hidden" name="mode" value="submitted" />
                    <input type="submit" name="Submit" class="button-primary" value="'.esc_attr(__('Save', 'fdsus')).'" />
                </p>
            </form>
        ';
    }
    
    /**
     * Send email when user signs up
     * 
     * @param    string  $to the email to send the message to
     * @param    int     $task_id
     * @return   bool
     */
    public function send_mail($to, $task_id)
    {
        if (($task = $this->data->get_task($task_id)) === false) {
            return false;
        }
        if (($sheet = $this->data->get_sheet($task->sheet_id)) === false) {
            return false;
        }
        
        $from = get_option('dls_sus_email_from');
        if (empty($from)) $from = get_bloginfo('admin_email');
        
        $subject = get_option('dls_sus_email_subject');
        if (empty($subject)) $subject = $this->email_default_subject;
        
        $headers = "From: ".get_bloginfo('name')." <" . sanitize_email($from) . ">" . PHP_EOL .
                "Reply-To: " . sanitize_email($from) . PHP_EOL .
                "Content-Type: text/plain; charset=iso-8859-1" . PHP_EOL;

        $message = "This message was sent to confirm that you signed up for..." . PHP_EOL . PHP_EOL .
            (($sheet->date != '0000-00-00') ? "Date: ".date(get_option('date_format'), strtotime($sheet->date)). PHP_EOL : "").
            "Event: " . wp_kses_post($sheet->title) . PHP_EOL .
            "What: " . wp_kses_post($task->title) . PHP_EOL . PHP_EOL .
            "If you need to change this or if this was sent in error, please contact us at " . sanitize_email($from) . PHP_EOL . PHP_EOL .
            "Thanks," . PHP_EOL .
            get_bloginfo('name') . PHP_EOL .
            get_bloginfo('url');

        return wp_mail($to, $subject, $message, $headers);
    }
    
    /**
     * Add settings link on plugin page
     * 
     * @param string $links
     * @return string
     */
    function admin_settings_link($links)
    {
        $settings_link = '<a href="options-general.php?page=' . $this->admin_settings_slug . '">Settings</a>';
        array_unshift($links, $settings_link); 
        return $links;
    }
    
    /**
     * Enqueue plugin css and js files
     */
    function add_css_and_js_to_frontend()
    {
        wp_register_style('dls-sus-style', plugins_url('css/style.css', __FILE__));
        wp_enqueue_style('dls-sus-style');
    }
    
    /**
     * Enqueue plugin's admin scripts
     */
    function add_scripts_to_admin()
    {
        wp_enqueue_script('jquery-ui-datepicker');
        wp_enqueue_script('jquery-ui-sortable');
        wp_enqueue_style( 'jquery.ui.theme', plugins_url( '/css/smoothness/jquery.ui.datepicker.css', __FILE__ ) );
    }
    
    /**
     * Enqueue plugin css and js files
     */
    function admin_head()
    {
        wp_enqueue_style('dls-sus-admin', plugins_url('css/admin.css', __FILE__));
        
        echo '
            <style type="text/css">
                #toplevel_page_dls-sus-settings_sheets .dashicons-before::before,
                #dls-sus-go-pro a::before {
                    font-family: "dls-sign-up-sheets";
                    content: "b";
                }
                
                #dls-sus-go-pro a {
                    vertical-align: middle;
                }
                
                #dls-sus-go-pro a::before {
                    margin-right: .4em;
                    vertical-align: middle;
                }
            </style>
        ';

        $pluginData = get_plugin_data(__FILE__);

        wp_enqueue_style(
            $this->plugin_prefix . '-icon-font',
            plugins_url('css/icon-font/styles.css', __FILE__),
            array(),
            $pluginData['Version']
        );
    }
    
    /**
     * Add to admin footer
     */
    public function admin_footer()
    {
        
        ?>
        <script type="text/javascript">
        (function($) {    
            $(document).ready(function(){
                if ($('.tasks LI').is('*')) {
                    var last_css_id = $(".tasks LI").last().attr('id');
                    var row_key = last_css_id.substr(last_css_id.indexOf("-") + 1);

                    $('.tasks').on('click', '.add-task-after', function () {
                        row_key++;
                        var new_row = '<li id="task-' + row_key + '">' +
                            '<input type="text" name="task_title[' + row_key + ']" value="" size="20">&nbsp;&nbsp;&nbsp;' +
                            ' # of People Needed: <input type="text" name="task_qty[' + row_key + ']" value="" size="5">' +
                            ' <input type="hidden" name="task_id[' + row_key + ']" value="">' +
                            ' <a href="#" class="add-task-after">+</a>' +
                            ' <a href="#" class="remove-task">-</a>' +
                        '</li>';
                        $(this).parent("LI").after(new_row);
                        return false;
                    });
                    $('.tasks').on('click', '.remove-task', function () {
                        if ($('.tasks LI').length == 1) {
                            $(this).prev().trigger('click');
                        }
                        $(this).parent("LI").remove();
                        return false;
                    });
                }
                
                $('.dls-sus-datepicker').datepicker({});
                
                $(".tasks").sortable({
                    distance: 5,
                    opacity: 0.6,
                    cursor: 'move'
                });
                
            });
        })(jQuery); 
        </script>
        <?php
        
    }

    /**
     * Override WordPress Footer
     *
     * @param string $admin_footer_text
     * @return string
     */
    public function admin_footer_text($admin_footer_text)
    {
        /*
        if (isset($_REQUEST['page']) && strpos($_REQUEST['page'], 'dls-sus-') === 0) {
            $admin_footer_text = '
                <a href="' . __('https://www.dlssoftwarestudios.com/sign-up-sheets-wordpress-plugin/', 'fdsus') . '" id="dls-sus-footer-logo" title="' . __('DLS Software Studios', 'fdsus') . '" target="_blank">' . __('DLS Software Studios', 'fdsus' ) . '</a>
                <span>' . sprintf(__('<a href="%s" target="_blank">Get Sign-up Sheets Pro &raquo;</a>', 'fdsus' ), __( 'https://www.dlssoftwarestudios.com/sign-up-sheets-wordpress-plugin/', 'fdsus')) . '</span>
            ';
        }
        */

        return $admin_footer_text;
    }

    /**
     * Duplicate plugin check
     */
    public function dup_plugin_check()
    {
        if (is_plugin_active('sign-up-sheets-pro/sign-up-sheets.php')) {
            deactivate_plugins(plugin_basename(__FILE__));
            add_action('admin_notices', array($this, 'dup_plugin_admin_notice'));
        }
    }

    /**
     * Duplicate plugin admin notice
     */
    function dup_plugin_admin_notice()
    {
        echo '
            <div id="'.$this->plugin_prefix.'-dup-plugin" class="error">
                <p>' . __('More than one Sign-up Sheets plugin was found. Please only activate one at a time.', 'fdsus') . '</p>
            </div>
        ';
    }
    
    /**
     * Activate the plugin
     */
    public function activate()
    {
        // Database Tables
        $sql = "CREATE TABLE {$this->data->tables['sheet']['name']} (
            id INT NOT NULL AUTO_INCREMENT,
            title VARCHAR(200) NOT NULL,
            details LONGTEXT NOT NULL,
            date DATE NOT NULL,
            trash BOOL NOT NULL DEFAULT FALSE,
            UNIQUE KEY id (id)
        );";
        $sql .= "CREATE TABLE {$this->data->tables['task']['name']} (
            id INT NOT NULL AUTO_INCREMENT,
            sheet_id INT NOT NULL,
            title VARCHAR(200) NOT NULL,
            qty INT NOT NULL DEFAULT 1,
            position INT NOT NULL,
            UNIQUE KEY id (id)
        );";
        $sql .= "CREATE TABLE {$this->data->tables['signup']['name']} (
            id INT NOT NULL AUTO_INCREMENT,
            task_id INT NOT NULL,
            firstname VARCHAR(100) NOT NULL,
            lastname VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL,
            phone VARCHAR(50) NOT NULL,
            UNIQUE KEY id (id)
        );";
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);

        add_option("dls_sus_db_version", $this->db_version);
        
        // Add custom role and capability
        add_role('signup_sheet_manager', __('Sign-up Sheet Manager', 'fdsus'));
        $role = get_role('signup_sheet_manager');
        if (is_object($role)) {
            $role->add_cap('manage_signup_sheets');
            $role->add_cap('read');
        }
        $role = get_role('administrator');
        if (is_object($role)) {
            $role->add_cap('manage_signup_sheets');
        }
    }
    
    /**
     * Deactivate the plugin
     */
    public function deactivate()
    {
        // Remove custom role and capability
        $role = get_role('signup_sheet_manager');
        if (is_object($role)) {
            $role->remove_cap('manage_signup_sheets');
            $role->remove_cap('read');
            remove_role('signup_sheet_manager');
        }
        $role = get_role('administrator');
        if (is_object($role)) {
            $role->remove_cap('manage_signup_sheets');
        }
    }
    
}

$dls_sus = new DLS_Sign_Up_Sheet();

endif;