<?php
hooks()->add_action('app_init', 'my_change_default_url_to_admin');

function my_change_default_url_to_admin()
{
    $CI = &get_instance();

    if (!is_client_logged_in() && !$CI->uri->segment(1)) {
        redirect(site_url('admin/authentication'));
    }
}

function get_staff_for_notification($source_staff)
{
    $roles_setting = get_option('staff_notification_roles');
    $allowed_role_ids = !empty($roles_setting) ? unserialize($roles_setting) : [];
    
    if(!is_array($allowed_role_ids)) {
        $allowed_role_ids = [];
    }
    
    $filtered_notify_staff = [];
    foreach($source_staff as $s) {
        if(in_array($s['role'], $allowed_role_ids)) {
            $filtered_notify_staff[] = $s;
        }
    }
    
    return $filtered_notify_staff;
}

function has_explicit_financial_year_permission($staff_id = '') {
    $staff_id = $staff_id == '' ? get_staff_user_id() : $staff_id;
    $CI = &get_instance();
    
    $table = (strpos(db_prefix(), 'tbl') !== false) ? db_prefix() . 'staff_permissions' : 'staff_permissions';
    
    $CI->db->where('staff_id', $staff_id);
    $CI->db->where('feature', 'financial_years_filter');
    $CI->db->where('capability', 'view');
    if ($CI->db->count_all_results($table) > 0) {
        return true;
    }
    
    // Check if the permission exists explicitly in the staff's role.
    // This is needed if the admin checked the role permission but didn't check
    // the 'Update all staff permissions' checkbox.
    $staff = $CI->db->select('role')->where('staffid', $staff_id)->get(db_prefix() . 'staff')->row();
    if ($staff && $staff->role) {
        $role = $CI->db->where('roleid', $staff->role)->get(db_prefix() . 'roles')->row();
        if ($role && !empty($role->permissions)) {
            $permissions = unserialize($role->permissions);
            if (is_array($permissions) && isset($permissions['financial_years_filter']) && in_array('view', $permissions['financial_years_filter'])) {
                return true;
            }
        }
    }
    
    return false;
}

/**
 * Check if the staff member has permission to access Target Market assign features
 * (Assign column, Bulk Action Assign, and Filter By Assigned)
 * Allowed only for staff with Managing Director and Board of Directors roles (or admin).
 *
 * @param string|int $staff_id
 * @return bool
 */
function has_target_market_assign_permission($staff_id = '')
{
    if (empty($staff_id)) {
        $staff_id = get_staff_user_id();
    }
    if (empty($staff_id)) {
        return false;
    }

    if (is_admin($staff_id)) {
        return true;
    }

    $staff = get_staff($staff_id);
    if (!$staff || empty($staff->role)) {
        return false;
    }

    // Role IDs: 2 = Managing Director, 9 = Director (Board of Directors)
    if (in_array((int)$staff->role, [2, 9])) {
        return true;
    }

    $CI = &get_instance();
    $role = $CI->db->select('name')->where('roleid', $staff->role)->get(db_prefix() . 'roles')->row();
    if ($role) {
        $role_name = strtolower(trim($role->name));
        $allowed_roles = [
            'managing director',
            'board of directors',
            'director',
            'board of director',
        ];
        if (in_array($role_name, $allowed_roles)) {
            return true;
        }
    }

    return false;
}

function can_access_target_market_assign($staff_id = '')
{
    return has_target_market_assign_permission($staff_id);
}
