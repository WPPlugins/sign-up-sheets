<?php
/**
 * Meta Boxes Model
 */

namespace FDSUS\Model;

use FDSUS\Id;
use FDSUS\Model\Sheet as SheetModel;

class MetaBoxes extends Base
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Get meta boxes
     *
     * @return array
     */
    public function get()
    {
        $trueFalse = array(
            ''      => __('Global', 'fdsus'),
            'true'  => __('True', 'fdsus'),
            'false' => __('False', 'fdsus'),
        );

        $metaBoxes = array(

            // General
            'general' => array(
                'id'        => SheetModel::POST_TYPE . '-general-meta',
                'title'     => __('General', 'fdsus'),
                'post_type' => SheetModel::POST_TYPE,
                'context'   => 'normal',
                'priority'  => 'high',
                'fields'    => array(
                    array(
                        'label' => __('Date', 'fdsus'),
                        'key' => Id::PREFIX . '_date',
                        'type' => 'datepicker',
                        'order' => 10,
                    ),
                ),
            ),

            // Tasks
            'tasks' => array(
                'id'        => SheetModel::POST_TYPE . '-tasks-meta',
                'title'     => __('Tasks', 'fdsus'),
                'post_type' => SheetModel::POST_TYPE,
                'context'   => 'normal',
                'priority'  => 'high',
                'fields'    => array(
                    array(
                        'label' => null,
                        'key' => 'dlssus_tasks',
                        'type' => 'repeater',
                        'fields' => array(
                            array(
                                'label' => __('What', 'fdsus'),
                                'key'   => 'title',
                                'type'  => 'text',
                                'order' => 10
                            ),
                            array(
                                'label' => __('# of Spots', 'fdsus'),
                                'key'   => 'qty',
                                'type'  => 'text',
                                'order' => 20
                            ),
                            array(
                                'label' => null,
                                'key'   => 'id',
                                'type'  => 'hidden',
                                'order' => 9999
                            ),
                            array(
                                'label' => null,
                                'key'   => 'task_row_type',
                                'type'  => 'hidden',
                                'order' => 9999
                            ),
                        ),
                    ),
                ),
            ),

            // Additional Settings
            'settings' => array(
                'id'        => SheetModel::POST_TYPE . '-settings-meta',
                'title'     => 'Additional Settings',
                'post_type' => SheetModel::POST_TYPE,
                'context'   => 'normal',
                'priority'  => 'low',
                'fields'    => array(
                    array(
                        'label'   => __('Set Phone as Optional', 'fdsus'),
                        'key'     => Id::PREFIX . '_optional_phone',
                        'type'    => 'select',
                        'options' => $trueFalse,
                        'order'   => 10,
                    ),
                    array(
                        'label'   => __('Set Address as Optional', 'fdsus'),
                        'key'     => Id::PREFIX . '_optional_address',
                        'type'    => 'select',
                        'options' => $trueFalse,
                        'order'   => 20,
                    ),
                    array(
                        'label'   => __('Hide Phone Field', 'fdsus'),
                        'key'     => Id::PREFIX . '_hide_phone',
                        'type'    => 'select',
                        'options' => $trueFalse,
                        'order'   => 30,
                    ),
                    array(
                        'label'   => __('Hide Address Fields', 'fdsus'),
                        'key'     => Id::PREFIX . '_hide_address',
                        'type'    => 'select',
                        'options' => $trueFalse,
                        'order'   => 40,
                    ),
                    array(
                        'label'  => __('Sheet Specific BCC', 'fdsus'),
                        'key'    => Id::PREFIX . '_sheet_bcc',
                        'type'   => 'text',
                        'append' => ' <em>' . __('Comma-separated list of emails to be copied on confirmations/removals', 'fdsus') . '</em>',
                        'order'  => 50,
                        'pro'    => true
                    ),
                    array(
                        'label'  => __('Reminder Schedule', 'fdsus'),
                        'key'    => Id::PREFIX . '_sheet_reminder_days',
                        'type'   => 'text',
                        'append' => ' <br><em>'
                            . __('Number of days before the date on the sign-up sheet that the email should be sent.  Use whole numbers, for example, to remind one day before use...', 'fdsus')
                            . ' <code>1</code> '
                            . __('(If this is blank Global setting is used. Global setting in Settings > Sign-up Sheets.)', 'fdsus')
                            . '</em>',
                        'order'  => 60,
                        'pro'    => true
                    ),
                    array(
                        'label'   => __('Compact Sign-ups', 'fdsus'),
                        'key'     => Id::PREFIX . '_compact_signups',
                        'type'    => 'select',
                        'options' => array('' => __('Global', 'fdsus'), 'true' => __('True', 'fdsus'), 'false' => __('False', 'fdsus')),
                        'append'  => ' <em>' . __('Show sign-up spots on one line with just # of open spots and a link to sign-up if open.', 'fdsus') . '</em>',
                        'order'   => 70,
                        'pro'     => true
                    ),
                    array(
                        'label'   => __('Enable Task Checkboxes', 'fdsus'),
                        'key'     => Id::PREFIX . '_use_task_checkboxes',
                        'type'    => 'select',
                        'options' => array('' => __('Global', 'fdsus'), 'true' => __('True', 'fdsus'), 'false' => __('False', 'fdsus')),
                        'order'   => 80,
                        'pro'     => true
                    ),
                    array(
                        'label'   => __('Enable task sign-up limit', 'fdsus'),
                        'key'     => Id::PREFIX . '_task_signup_limit',
                        'type'    => 'select',
                        'options' => array('' => __('Global', 'fdsus'), 'true' => __('True', 'fdsus'), 'false' => __('False', 'fdsus')),
                        'order'   => 90,
                        'pro'     => true
                    ),
                    array(
                        'label'   => __('Enable contiguous task sign-up limit', 'fdsus'),
                        'key'     => Id::PREFIX . '_contiguous_task_signup_limit',
                        'type'    => 'select',
                        'options' => array('' => __('Global', 'fdsus'), 'true' => __('True', 'fdsus'), 'false' => __('False', 'fdsus')),
                        'order'   => 100,
                        'pro'     => true
                    ),
                    array(
                        'label'  => 'Confirmation Email Message',
                        'key'    => Id::PREFIX . '_sheet_email_conf_message',
                        'type'   => 'textarea',
                        'append' => ' <br><em>' . __('Global setting in Settings > Sign-up Sheets', 'fdsus') . '</em>',
                        'order'  => 110,
                        'pro'    => true
                    ),
                    array(
                        'label'  => __('Reminder Email Message', 'fdsus'),
                        'key'    => Id::PREFIX . '_sheet_email_message',
                        'type'   => 'textarea',
                        'append' => ' <br><em>' . __('Global setting in Settings > Sign-up Sheets', 'fdsus') . '</em>',
                        'order'  => 120,
                        'pro'    => true
                    ),
                ),
            ),

        );

        /**
         * Filter for sheet meta boxes array
         *
         * @param array $metaBoxes
         *
         * @return array
         * @since 2.2
         */
        $metaBoxes = apply_filters('fdsus_sheet_meta_boxes', $metaBoxes);

        // Include Pro settings
        foreach ($metaBoxes as $key => $metaBox) {
            if (!empty($metaBox['fields']) && is_array($metaBox['fields'])) {
                foreach ($metaBox['fields'] as $subKey => $subField) {
                    if (!empty($subField['pro'])) {
                        if (!Id::isPro()) {
                            $metaBoxes[$key]['fields'][$subKey]['label'] = '<span class="dls-sus-pro" title="Pro Feature">Pro</span> ' . $metaBoxes[$key]['fields'][$subKey]['label'];
                            $metaBoxes[$key]['fields'][$subKey]['key'] = 'pro_feature_' . (int)$key . '_' . (int)$subKey;
                        }
                        $metaBoxes[$key]['fields'][$subKey]['disabled'] = !Id::isPro();
                        $metaBoxes[$key]['fields'][$subKey]['wrap_class'] = Id::isPro() ? '' : 'fdsus-pro-setting';
                    }
                }
            }
        }

        return $metaBoxes;
    }
}