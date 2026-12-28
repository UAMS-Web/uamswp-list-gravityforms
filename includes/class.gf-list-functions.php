<?php

/*
 * Loaded by UAMS\GF_List\bootstrap() only on a multisite network with Gravity
 * Forms loaded (includes/gf-list.php), so nothing here checks either again.
 */

/**
 * Lists the Gravity Forms of one site, with the pages that embed each form.
 *
 * @param  int  $site_id  The blog ID.
 * @return list<array{site_id: int, site_name: string, site_url: string, form_id: int|string, form_title: string, form_status: string, form_links: string}>
 */
function get_gravity_forms_for_site(int $site_id): array
{
    switch_to_blog($site_id); // Change site
    $forms = GFAPI::get_forms(); // Retrieves all forms from this site
    $site_name = get_bloginfo('name'); // Name of site
    $site_url = get_bloginfo('url');
    $forms_details = [];
    foreach ($forms as $form) {
        $form_links = '';
        // Search through pages for form ID
        $pages = search_for_specific_gravity_form($form['id']);
        foreach ($pages as $page) {
            $form_links .= '<a href="'.get_edit_post_link($page).'">'.esc_html(get_the_title($page)).'</a><br>';
        }

        $forms_details[] = [
            'site_id' => $site_id,
            'site_name' => $site_name,
            'site_url' => $site_url,
            'form_id' => $form['id'],
            'form_title' => $form['title'],
            'form_status' => $form['is_active'] ? 'Active' : 'Inactive',
            'form_links' => $form_links ?: 'None',
        ];
    }
    restore_current_blog();

    return $forms_details;
}

add_action('network_admin_menu', 'gf_list_admin_menu');
function gf_list_admin_menu(): void
{
    add_menu_page(
        'List All Gravity Forms',
        'List Gravity Forms',
        'manage_network_options',
        'gf-list',
        'gf_list_admin_page',
        'dashicons-forms'
    );
}

function gf_list_admin_page(): void
{ ?>
    <div class="wrap">
        <h1>All Gravity Forms on Network</h1>
    <?php
        $all_forms = [];
    // `get_sites()` returns at most 100 sites by default; `number` 0 removes the limit.
    $sites = get_sites(['number' => 0]);
    foreach ($sites as $site) {
        // `WP_Site::$blog_id` is a numeric string; the per-site lookup takes an integer.
        // This file does not declare strict_types, so the call coerces the string the same way.
        // owner: @joshdaugherty, review: 2027-01-26
        // @pest-mutate-ignore: RemoveIntegerCast
        $site_id = (int) $site->blog_id;
        $all_forms = array_merge($all_forms, get_gravity_forms_for_site($site_id));
    }
    if ($all_forms !== []) {
        echo '<table border="1" cellpadding="5" cellspacing="0">';
        echo '<tr><th>Site ID</th><th>Site Name</th><th>Form ID</th><th>Form Name</th><th>Form Status</th><th>&nbsp;</th><th>Pages with Form</th></tr>';
        foreach ($all_forms as $form) {
            echo '<tr>';
            echo '<td>'.esc_html((string) $form['site_id']).'</td>';
            echo '<td><a href="'.esc_html($form['site_url']).'/wp-admin/">'.esc_html($form['site_name']).'</a></td>';
            echo '<td>'.esc_html((string) $form['form_id']).'</td>';
            echo '<td>'.esc_html($form['form_title']).'</td>';
            echo '<td>'.esc_html($form['form_status']).'</td>';
            echo '<td><a href="'.esc_html($form['site_url']).'/wp-admin/admin.php?page=gf_edit_forms&id='.esc_html((string) $form['form_id']).'">View Form</a></td>';
            echo '<td>'.$form['form_links'].'</td>';
            echo '</tr>';
        }
        echo '</table>';
    } else {
        echo 'No forms found in network sites.';
    }
    ?>
    </div>
    <?php
}

/**
 * @param  int|string  $form_id  The Gravity Forms form ID; Gravity Forms returns it as an integer or a numeric string.
 * @return list<int> The IDs of the pages that embed the form, once per matching block.
 */
function search_for_specific_gravity_form(int|string $form_id): array
{
    // Define the post types to search through (in this case, only pages)
    $post_types = ['page'];

    $ids = [];

    // Set up the arguments for WP_Query
    $args = [
        'post_type' => $post_types,
        'posts_per_page' => -1, // Retrieve all posts
    ];

    // Run the query to get all pages
    $query = new WP_Query($args);

    // Check if there are any results
    if ($query->have_posts()) {
        while ($query->have_posts()) {
            $query->the_post();

            // Get the content of the page
            $content = get_the_content();

            $blocks = parse_blocks($content);

            foreach ($blocks as $block) {
                if ($block['blockName'] === 'gravityforms/form') {
                    if (isset($block['attrs']['formId']) && ($block['attrs']['formId'] == $form_id)) {
                        // get_the_ID() is false only outside the loop, which cannot happen after the_post().
                        $post_id = get_the_ID();
                        if ($post_id !== false) {
                            $ids[] = $post_id;
                        }
                    }
                }
            }
        }
    }

    // Reset post data to avoid conflicts with other queries
    wp_reset_postdata();

    return $ids;
}
