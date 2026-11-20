<?php

defined('BASEPATH') or exit('No direct script access allowed');

$aColumns = [
    db_prefix() . 'taskstimers.staff_id as staff_id',
    'CONCAT(' . db_prefix() . 'staff.firstname, " ", ' . db_prefix() . 'staff.lastname) as staff_name',
    'DATE(FROM_UNIXTIME(' . db_prefix() . 'taskstimers.start_time)) as work_date',
    'SUM(CASE WHEN ' . db_prefix() . 'taskstimers.end_time IS NULL THEN (UNIX_TIMESTAMP() - ' . db_prefix() . 'taskstimers.start_time) ELSE (' . db_prefix() . 'taskstimers.end_time - ' . db_prefix() . 'taskstimers.start_time) END) as total_seconds',
];

$sIndexColumn = 'id';
$sTable       = db_prefix() . 'taskstimers';

$join = [
    'LEFT JOIN ' . db_prefix() . 'tasks ON ' . db_prefix() . 'tasks.id = ' . db_prefix() . 'taskstimers.task_id',
    'LEFT JOIN ' . db_prefix() . 'staff ON ' . db_prefix() . 'staff.staffid = ' . db_prefix() . 'taskstimers.staff_id',
];

$where = [];

$staff_id = false;

if (!is_admin()) {
    $staff_id = get_staff_user_id();
} elseif ($this->ci->input->post('staff_id')) {
    $staff_id = $this->ci->input->post('staff_id');
} elseif ($view_all == false) {
    $staff_id = get_staff_user_id();
}

if ($staff_id != false) {
    $where[] = 'AND ' . db_prefix() . 'taskstimers.staff_id=' . $staff_id;
}

$project_ids = $this->ci->input->post('project_id');

if ($project_ids && is_array($project_ids)) {
    $project_ids = array_filter($project_ids, function ($value) {
        return $value !== '';
    });

    if (count($project_ids) > 0) {
        array_push($where, 'AND task_id IN (SELECT id FROM ' . db_prefix() . 'tasks WHERE rel_type = "project" AND rel_id IN (' . implode(',', $project_ids) . '))');
    }
}

if ($this->ci->input->post('clientid') && !$this->ci->input->post('project_id')) {
    $customer_id = $this->ci->input->post('clientid');

    array_push($where, 'AND (
                (rel_id IN (SELECT id FROM ' . db_prefix() . 'invoices WHERE clientid=' . $customer_id . ') AND rel_type="invoice")
                OR
                (rel_id IN (SELECT id FROM ' . db_prefix() . 'estimates WHERE clientid=' . $customer_id . ') AND rel_type="estimate")
                OR
                (rel_id IN (SELECT id FROM ' . db_prefix() . 'contracts WHERE client=' . $customer_id . ') AND rel_type="contract")
                OR
                ( rel_id IN (SELECT ticketid FROM ' . db_prefix() . 'tickets WHERE userid=' . $customer_id . ') AND rel_type="ticket")
                OR
                (rel_id IN (SELECT id FROM ' . db_prefix() . 'expenses WHERE clientid=' . $customer_id . ') AND rel_type="expense")
                OR
                (rel_id IN (SELECT id FROM ' . db_prefix() . 'proposals WHERE rel_id=' . $customer_id . ' AND rel_type="customer") AND rel_type="proposal")
                OR
                (rel_id IN (SELECT userid FROM ' . db_prefix() . 'clients WHERE userid=' . $customer_id . ') AND rel_type="customer")
                OR
                (rel_id IN (SELECT id FROM ' . db_prefix() . 'projects WHERE clientid=' . $customer_id . ') AND rel_type="project")
                )');
}

$filter = $this->ci->input->post('range');
if ($filter != 'period') {
    if ($filter == 'today') {
        $beginOfDay = strtotime('midnight');
        $endOfDay   = strtotime('tomorrow', $beginOfDay) - 1;
        array_push($where, ' AND start_time BETWEEN ' . $beginOfDay . ' AND ' . $endOfDay);
    } elseif ($filter == 'this_month') {
        $beginThisMonth = date('Y-m-01');
        $endThisMonth   = date('Y-m-t 23:59:59');
        array_push($where, ' AND start_time BETWEEN ' . strtotime($beginThisMonth) . ' AND ' . strtotime($endThisMonth));
    } elseif ($filter == 'last_month') {
        $beginLastMonth = date('Y-m-01', strtotime('-1 MONTH'));
        $endLastMonth   = date('Y-m-t 23:59:59', strtotime('-1 MONTH'));
        array_push($where, ' AND start_time BETWEEN ' . strtotime($beginLastMonth) . ' AND ' . strtotime($endLastMonth));
    } elseif ($filter == 'this_week') {
        $beginThisWeek = date('Y-m-d', strtotime('monday this week'));
        $endThisWeek   = date('Y-m-d 23:59:59', strtotime('sunday this week'));
        array_push($where, ' AND start_time BETWEEN ' . strtotime($beginThisWeek) . ' AND ' . strtotime($endThisWeek));
    } elseif ($filter == 'last_week') {
        $beginLastWeek = date('Y-m-d', strtotime('monday last week'));
        $endLastWeek   = date('Y-m-d 23:59:59', strtotime('sunday last week'));
        array_push($where, ' AND start_time BETWEEN ' . strtotime($beginLastWeek) . ' AND ' . strtotime($endLastWeek));
    }
} else {
    $start_date = to_sql_date($this->ci->input->post('period-from'));
    $end_date   = to_sql_date($this->ci->input->post('period-to'));
    array_push($where, ' AND start_time BETWEEN ' . strtotime($start_date . ' 00:00:00') . ' AND ' . strtotime($end_date . ' 23:59:00'));
}

$sGroupBy = 'GROUP BY ' . db_prefix() . 'taskstimers.staff_id, DATE(FROM_UNIXTIME(' . db_prefix() . 'taskstimers.start_time)), ' . db_prefix() . 'staff.firstname, ' . db_prefix() . 'staff.lastname';

$result = data_tables_init(
    $aColumns,
    $sIndexColumn,
    $sTable,
    $join,
    $where,
    [],
    $sGroupBy
);

$output  = $result['output'];
$rResult = $result['rResult'];

// Calculate total logged time for footer across filtered records
$totalDailySeconds = 0;
$chartWhere = implode(' ', $where);
$chartWhere = ltrim($chartWhere, 'AND ');
$totalQuery = $this->ci->db->query('SELECT SUM(CASE WHEN end_time IS NULL THEN (UNIX_TIMESTAMP() - start_time) ELSE (end_time - start_time) END) as total_logged_time_h FROM ' . db_prefix() . 'taskstimers LEFT JOIN ' . db_prefix() . 'tasks ON ' . db_prefix() . 'tasks.id = ' . db_prefix() . 'taskstimers.task_id WHERE ' . (trim($chartWhere) ? trim($chartWhere) : '1=1'))->row();

if ($totalQuery && $totalQuery->total_logged_time_h) {
    $totalDailySeconds = (int) $totalQuery->total_logged_time_h;
}

$output['logged_time'] = [
    'total_logged_time_h' => seconds_to_time_format($totalDailySeconds, true),
];

$sno = 1 + (int) $this->ci->input->post('start');
foreach ($rResult as $aRow) {
    $row = [];

    // 1. Serial No.
    $row[] = $sno++;

    // 2. Staff Name
    if (is_admin()) {
        $row[] = '<a href="' . admin_url('staff/member/' . $aRow['staff_id']) . '" target="_blank">' . html_escape($aRow['staff_name']) . '</a>';
    } else {
        $row[] = '<a href="' . admin_url('staff/profile/' . $aRow['staff_id']) . '">' . html_escape($aRow['staff_name']) . '</a>';
    }

    // 3. Date
    $row[] = _d($aRow['work_date']);

    // 4. Total Hours (Daily Working Hours)
    $row[] = seconds_to_time_format((int) $aRow['total_seconds'], true);

    $output['aaData'][] = $row;
}
