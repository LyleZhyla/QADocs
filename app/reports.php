<?php

declare(strict_types=1);

function report_dataset(array $filters): array
{
    $type = $filters['reportType'];
    return match ($type) {
        'users' => report_users($filters),
        'office_documents' => report_office_documents($filters),
        'document_status' => report_document_status($filters),
        'pending' => report_pending_documents($filters),
        'review_due' => report_review_due($filters),
        'approvals' => report_approvals($filters),
        'revisions' => report_revisions($filters),
        'activity' => report_activity($filters),
        'template_requests' => report_template_requests($filters),
        'calendar' => report_calendar($filters),
        'office_performance' => report_office_performance($filters),
        'processing_time' => report_processing_time($filters),
        'archived' => report_archived($filters),
        default => report_document_inventory($filters),
    };
}

function report_result(string $title, string $description, array $columns, string $sql, array $params): array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return compact('title', 'description', 'columns') + ['rows' => $stmt->fetchAll()];
}

function report_add_filter(array &$conditions, array &$params, string $sql, mixed $value): void
{
    if ($value !== '' && $value !== 0) {
        $conditions[] = $sql;
        $params[] = $value;
    }
}

function report_office_filter(array &$conditions, array &$params, array $filters, string $column): void
{
    report_add_filter($conditions, $params, $column . ' = ?', $filters['office']);
}

function report_document_inventory(array $f): array
{
    [$where, $params] = report_document_conditions($f);
    $conditions = [$where];
    if ($f['userId']) { $conditions[] = 'd.owner_id = ?'; $params[] = $f['userId']; }
    $sql = "SELECT d.code, d.title, d.category, d.office, u.name owner, d.current_version version,
                   d.status, d.confidentiality, d.effective_date, d.review_date,
                   (SELECT COUNT(*) FROM document_versions v WHERE v.document_id=d.id) revisions,
                   d.updated_at
            FROM documents d JOIN users u ON u.id=d.owner_id
            WHERE " . implode(' AND ', $conditions) . ' ORDER BY d.updated_at DESC';
    return report_result('Document inventory', 'Master register of controlled documents and their current versions.', [
        'code'=>'Code','title'=>'Document','category'=>'Category','office'=>'Office','owner'=>'Owner','version'=>'Version',
        'status'=>'Status','confidentiality'=>'Access','effective_date'=>'Effective date','review_date'=>'Review date','revisions'=>'Versions','updated_at'=>'Updated'
    ], $sql, $params);
}

function report_users(array $f): array
{
    require_role('admin');
    $c = ['DATE(u.created_at) BETWEEN ? AND ?']; $p = [$f['dateFrom'], $f['dateTo']];
    report_office_filter($c, $p, $f, 'u.office');
    report_add_filter($c, $p, 'u.id = ?', $f['userId']);
    report_add_filter($c, $p, 'u.role = ?', $f['role']);
    if ($f['accountStatus'] !== '') { $c[] = 'u.is_active = ?'; $p[] = $f['accountStatus'] === 'active' ? 1 : 0; }
    $sql = "SELECT u.name, u.email, u.role, u.office, IF(u.is_active=1,'Active','Inactive') account_status,
                   u.last_login_at, u.created_at,
                   (SELECT COUNT(*) FROM documents d WHERE d.owner_id=u.id) documents,
                   (SELECT COUNT(*) FROM activity_logs a WHERE a.user_id=u.id) actions
            FROM users u WHERE " . implode(' AND ', $c) . ' ORDER BY u.office,u.name';
    return report_result('User accounts', 'Account status, access assignment, login activity, and record ownership.', [
        'name'=>'User','email'=>'Email','role'=>'Role','office'=>'Office','account_status'=>'Status','last_login_at'=>'Last login','documents'=>'Documents','actions'=>'Logged actions','created_at'=>'Created'
    ], $sql, $p);
}

function report_office_documents(array $f): array
{
    $c = ['DATE(d.created_at) BETWEEN ? AND ?']; $p = [$f['dateFrom'], $f['dateTo']];
    report_office_filter($c, $p, $f, 'd.office');
    report_add_filter($c, $p, 'd.category = ?', $f['category']);
    $sql = "SELECT d.office, COUNT(*) total_documents,
                   SUM(d.status IN ('approved_for_printing','released')) controlled,
                   SUM(d.status IN ('draft','for_dcc_review','for_dco_review','under_dco_review','endorsed_to_qa_director','under_final_review','resubmitted')) pending,
                   SUM(d.status IN ('for_revision','returned_by_dcc','returned_by_qa_director')) for_revision,
                   SUM(d.status='archived') archived,
                   COUNT(DISTINCT d.owner_id) document_owners
            FROM documents d WHERE " . implode(' AND ', $c) . ' GROUP BY d.office ORDER BY total_documents DESC,d.office';
    return report_result('Documents per office', 'Repository volume and workflow counts grouped by owner office.', [
        'office'=>'Office','total_documents'=>'Documents','controlled'=>'Controlled','pending'=>'Pending','for_revision'=>'For revision','archived'=>'Archived','document_owners'=>'Owners'
    ], $sql, $p);
}

function report_document_status(array $f): array
{
    $c = ['DATE(d.created_at) BETWEEN ? AND ?']; $p = [$f['dateFrom'], $f['dateTo']];
    report_office_filter($c, $p, $f, 'd.office');
    report_add_filter($c, $p, 'd.status = ?', $f['status']);
    report_add_filter($c, $p, 'd.category = ?', $f['category']);
    $sql = "SELECT d.status, COUNT(*) documents, COUNT(DISTINCT d.office) offices,
                   MIN(d.created_at) oldest_record, MAX(d.updated_at) latest_update
            FROM documents d WHERE " . implode(' AND ', $c) . ' GROUP BY d.status ORDER BY documents DESC';
    return report_result('Document status summary', 'Document counts and activity range for every workflow stage.', [
        'status'=>'Status','documents'=>'Documents','offices'=>'Offices','oldest_record'=>'Oldest record','latest_update'=>'Latest update'
    ], $sql, $p);
}

function report_pending_documents(array $f): array
{
    $terminal = "'released','archived','rejected','approved_for_printing'";
    $c = ["d.status NOT IN ({$terminal})", 'DATE(d.created_at) BETWEEN ? AND ?']; $p = [$f['dateFrom'], $f['dateTo']];
    report_office_filter($c, $p, $f, 'd.office');
    report_add_filter($c, $p, 'd.status = ?', $f['status']);
    report_add_filter($c, $p, 'd.owner_id = ?', $f['userId']);
    $sql = "SELECT d.code, d.title, d.office, u.name owner, d.status,
                   CASE WHEN d.status IN ('for_dcc_review','returned_by_dcc') THEN 'DCC / Office'
                        WHEN d.status IN ('for_dco_review','under_dco_review','for_revision','returned_by_qa_director') THEN 'DCO / Owner'
                        WHEN d.status IN ('endorsed_to_qa_director','under_final_review') THEN 'QA Director'
                        ELSE 'Document owner' END responsible,
                   DATEDIFF(CURDATE(),DATE(d.updated_at)) pending_days, d.updated_at last_action
            FROM documents d JOIN users u ON u.id=d.owner_id WHERE " . implode(' AND ', $c) . ' ORDER BY pending_days DESC';
    return report_result('Pending documents', 'Open workflow items, responsible roles, and aging since the last action.', [
        'code'=>'Code','title'=>'Document','office'=>'Office','owner'=>'Owner','status'=>'Stage','responsible'=>'Responsible','pending_days'=>'Days pending','last_action'=>'Last action'
    ], $sql, $p);
}

function report_review_due(array $f): array
{
    $c = ['d.review_date IS NOT NULL', 'd.review_date BETWEEN ? AND ?']; $p = [$f['dateFrom'], $f['dateTo']];
    report_office_filter($c, $p, $f, 'd.office');
    report_add_filter($c, $p, 'd.owner_id = ?', $f['userId']);
    $sql = "SELECT d.code,d.title,d.office,u.name owner,d.status,d.review_date,
                   DATEDIFF(d.review_date,CURDATE()) days_remaining,
                   CASE WHEN d.review_date<CURDATE() THEN 'Overdue'
                        WHEN d.review_date<=DATE_ADD(CURDATE(),INTERVAL 7 DAY) THEN 'Due within 7 days'
                        WHEN d.review_date<=DATE_ADD(CURDATE(),INTERVAL 30 DAY) THEN 'Due within 30 days'
                        ELSE 'Scheduled' END due_status
            FROM documents d JOIN users u ON u.id=d.owner_id WHERE " . implode(' AND ', $c) . ' ORDER BY d.review_date';
    return report_result('Review due and overdue', 'Scheduled document reviews with urgency and remaining days.', [
        'code'=>'Code','title'=>'Document','office'=>'Office','owner'=>'Owner','status'=>'Workflow status','review_date'=>'Review date','days_remaining'=>'Days remaining','due_status'=>'Due status'
    ], $sql, $p);
}

function report_approvals(array $f): array
{
    $c = ['DATE(a.decided_at) BETWEEN ? AND ?']; $p = [$f['dateFrom'], $f['dateTo']];
    report_office_filter($c, $p, $f, 'd.office');
    report_add_filter($c, $p, 'a.approver_id = ?', $f['userId']);
    report_add_filter($c, $p, 'a.decision = ?', $f['decision']);
    $sql = "SELECT d.code,d.title,d.office,v.version,u.name approver,a.decision,a.remarks,a.decided_at,
                   TIMESTAMPDIFF(DAY,d.created_at,a.decided_at) processing_days
            FROM approvals a JOIN documents d ON d.id=a.document_id JOIN document_versions v ON v.id=a.document_version_id
            JOIN users u ON u.id=a.approver_id WHERE " . implode(' AND ', $c) . ' ORDER BY a.decided_at DESC';
    return report_result('Approval decisions', 'Final decisions, remarks, approved versions, and elapsed processing time.', [
        'code'=>'Code','title'=>'Document','office'=>'Office','version'=>'Version','approver'=>'Approver','decision'=>'Decision','remarks'=>'Remarks','processing_days'=>'Days to decision','decided_at'=>'Decision date'
    ], $sql, $p);
}

function report_revisions(array $f): array
{
    $c = ['DATE(v.created_at) BETWEEN ? AND ?']; $p = [$f['dateFrom'], $f['dateTo']];
    report_office_filter($c, $p, $f, 'd.office');
    report_add_filter($c, $p, 'v.uploaded_by = ?', $f['userId']);
    report_add_filter($c, $p, 'd.category = ?', $f['category']);
    $sql = "SELECT d.code,d.title,d.office,v.version,v.file_name,v.change_summary,u.name uploaded_by,
                   IF(v.is_locked=1,'Locked','Working') version_status,v.created_at
            FROM document_versions v JOIN documents d ON d.id=v.document_id JOIN users u ON u.id=v.uploaded_by
            WHERE " . implode(' AND ', $c) . ' ORDER BY v.created_at DESC';
    return report_result('Document revision history', 'Uploaded versions, change summaries, contributors, and lock status.', [
        'code'=>'Code','title'=>'Document','office'=>'Office','version'=>'Version','file_name'=>'File','change_summary'=>'Change summary','uploaded_by'=>'Uploaded by','version_status'=>'Status','created_at'=>'Uploaded'
    ], $sql, $p);
}

function report_activity(array $f): array
{
    require_role('admin');
    $c = ['DATE(a.created_at) BETWEEN ? AND ?']; $p = [$f['dateFrom'], $f['dateTo']];
    report_add_filter($c, $p, 'a.user_id = ?', $f['userId']);
    report_office_filter($c, $p, $f, 'u.office');
    report_add_filter($c, $p, 'u.role = ?', $f['role']);
    $sql = "SELECT COALESCE(u.name,'System') user_name,COALESCE(u.email,'—') email,COALESCE(u.role,'system') role,
                   COALESCE(u.office,'—') office,a.action,a.subject_type,a.subject_id,a.description,a.created_at
            FROM activity_logs a LEFT JOIN users u ON u.id=a.user_id WHERE " . implode(' AND ', $c) . ' ORDER BY a.created_at DESC';
    return report_result('User activity and audit trail', 'Account actions and affected records for compliance review.', [
        'user_name'=>'User','email'=>'Email','role'=>'Role','office'=>'Office','action'=>'Action','subject_type'=>'Record type','subject_id'=>'Record ID','description'=>'Description','created_at'=>'Date and time'
    ], $sql, $p);
}

function report_template_requests(array $f): array
{
    $c = ['DATE(r.created_at) BETWEEN ? AND ?']; $p = [$f['dateFrom'], $f['dateTo']];
    report_office_filter($c, $p, $f, 'requester.office');
    report_add_filter($c, $p, 'r.requester_id = ?', $f['userId']);
    report_add_filter($c, $p, 'r.status = ?', $f['requestStatus']);
    $sql = "SELECT r.request_number,d.code,d.title,requester.name requester,requester.office,r.purpose,r.needed_by,r.status,
                   COALESCE(processor.name,'—') processed_by,r.processed_at,
                   CASE WHEN r.processed_at IS NULL THEN DATEDIFF(CURDATE(),DATE(r.created_at)) ELSE TIMESTAMPDIFF(DAY,r.created_at,r.processed_at) END processing_days,
                   r.created_at
            FROM template_requests r JOIN documents d ON d.id=r.document_id JOIN users requester ON requester.id=r.requester_id
            LEFT JOIN users processor ON processor.id=r.processed_by WHERE " . implode(' AND ', $c) . ' ORDER BY r.created_at DESC';
    return report_result('Template requests', 'Demand, requester, decision status, and processing turnaround.', [
        'request_number'=>'Request','code'=>'Template code','title'=>'Template','requester'=>'Requester','office'=>'Office','purpose'=>'Purpose','needed_by'=>'Needed by','status'=>'Status','processed_by'=>'Processed by','processing_days'=>'Processing days','created_at'=>'Requested'
    ], $sql, $p);
}

function report_calendar(array $f): array
{
    $c = ['DATE(e.start_at) BETWEEN ? AND ?']; $p = [$f['dateFrom'], $f['dateTo']];
    report_add_filter($c, $p, 'e.created_by = ?', $f['userId']);
    report_add_filter($c, $p, 'e.event_type = ?', $f['eventType']);
    report_office_filter($c, $p, $f, 'u.office');
    $sql = "SELECT e.title,e.event_type,e.start_at,e.end_at,e.location,e.description,u.name organizer,u.office,
                   CASE WHEN DATE(e.start_at)<CURDATE() THEN 'Past' WHEN DATE(e.start_at)=CURDATE() THEN 'Today' ELSE 'Upcoming' END schedule_status
            FROM qa_events e JOIN users u ON u.id=e.created_by WHERE " . implode(' AND ', $c) . ' ORDER BY e.start_at';
    return report_result('QA calendar activities', 'Scheduled audits, reviews, training, meetings, and deadlines.', [
        'title'=>'Activity','event_type'=>'Type','start_at'=>'Starts','end_at'=>'Ends','location'=>'Location','organizer'=>'Organizer','office'=>'Office','schedule_status'=>'Schedule status','description'=>'Details'
    ], $sql, $p);
}

function report_office_performance(array $f): array
{
    $c = ['DATE(d.created_at) BETWEEN ? AND ?']; $p = [$f['dateFrom'], $f['dateTo']];
    report_office_filter($c, $p, $f, 'd.office');
    $sql = "SELECT d.office,COUNT(*) total_documents,
                   SUM(d.status='released') released,
                   SUM(d.status IN ('for_dcc_review','for_dco_review','under_dco_review','endorsed_to_qa_director','under_final_review','resubmitted')) pending,
                   SUM(d.status IN ('for_revision','returned_by_dcc','returned_by_qa_director')) for_revision,
                   SUM(d.review_date<CURDATE() AND d.status NOT IN ('archived','rejected')) overdue_reviews,
                   COUNT(DISTINCT d.owner_id) contributors,
                   ROUND(AVG(CASE WHEN d.released_at IS NOT NULL THEN TIMESTAMPDIFF(DAY,d.created_at,d.released_at) END),1) avg_release_days
            FROM documents d WHERE " . implode(' AND ', $c) . ' GROUP BY d.office ORDER BY released DESC,total_documents DESC';
    return report_result('Office performance overview', 'Objective workload, completion, aging, and turnaround measures by office.', [
        'office'=>'Office','total_documents'=>'Documents','released'=>'Released','pending'=>'Pending','for_revision'=>'For revision','overdue_reviews'=>'Overdue reviews','contributors'=>'Contributors','avg_release_days'=>'Avg. release days'
    ], $sql, $p);
}

function report_processing_time(array $f): array
{
    $c = ['DATE(d.created_at) BETWEEN ? AND ?']; $p = [$f['dateFrom'], $f['dateTo']];
    report_office_filter($c, $p, $f, 'd.office');
    report_add_filter($c, $p, 'd.owner_id = ?', $f['userId']);
    $sql = "SELECT d.code,d.title,d.office,u.name owner,d.status,
                   TIMESTAMPDIFF(DAY,d.created_at,COALESCE(d.released_at,d.approved_at,d.updated_at)) total_days,
                   TIMESTAMPDIFF(DAY,d.created_at,MIN(CASE WHEN h.to_status IN ('for_dco_review','under_dco_review') THEN h.changed_at END)) days_to_dco,
                   TIMESTAMPDIFF(DAY,d.created_at,MIN(CASE WHEN h.to_status IN ('endorsed_to_qa_director','under_final_review') THEN h.changed_at END)) days_to_director,
                   TIMESTAMPDIFF(DAY,d.created_at,MIN(CASE WHEN h.to_status='approved_for_printing' THEN h.changed_at END)) days_to_approval,
                   d.created_at,d.released_at
            FROM documents d JOIN users u ON u.id=d.owner_id LEFT JOIN document_status_history h ON h.document_id=d.id
            WHERE " . implode(' AND ', $c) . ' GROUP BY d.id ORDER BY total_days DESC';
    return report_result('Document processing time', 'Elapsed days to review stages, final approval, and release.', [
        'code'=>'Code','title'=>'Document','office'=>'Office','owner'=>'Owner','status'=>'Status','days_to_dco'=>'Days to DCO','days_to_director'=>'Days to Director','days_to_approval'=>'Days to approval','total_days'=>'Total days','created_at'=>'Created','released_at'=>'Released'
    ], $sql, $p);
}

function report_archived(array $f): array
{
    $c = ["d.status IN ('archived','rejected')", 'DATE(COALESCE(d.archived_at,d.updated_at)) BETWEEN ? AND ?']; $p = [$f['dateFrom'], $f['dateTo']];
    report_office_filter($c, $p, $f, 'd.office');
    report_add_filter($c, $p, 'd.category = ?', $f['category']);
    $sql = "SELECT d.code,d.title,d.category,d.office,u.name owner,d.current_version version,d.status,
                   (SELECT COUNT(*) FROM document_versions v WHERE v.document_id=d.id) versions,
                   d.archived_at,d.updated_at
            FROM documents d JOIN users u ON u.id=d.owner_id WHERE " . implode(' AND ', $c) . ' ORDER BY COALESCE(d.archived_at,d.updated_at) DESC';
    return report_result('Archived and superseded documents', 'Retired, rejected, and historical controlled-document records.', [
        'code'=>'Code','title'=>'Document','category'=>'Category','office'=>'Office','owner'=>'Owner','version'=>'Final version','versions'=>'Version count','status'=>'Status','archived_at'=>'Archived','updated_at'=>'Last update'
    ], $sql, $p);
}

function report_display_value(string $key, mixed $value): string
{
    if ($value === null || $value === '') return '—';
    if ($key === 'role') return role_label((string) $value);
    if (in_array($key, ['status','category','role','decision','event_type','confidentiality','action','subject_type'], true)) {
        return status_label(strtolower((string) $value));
    }
    if (preg_match('/(_at|_date|last_login|last_action|oldest_record|latest_update)$/', $key)) {
        return format_date((string) $value, str_contains($key, 'date') ? 'M j, Y' : 'M j, Y · g:i A');
    }
    return (string) $value;
}

function report_download(array $dataset, array $filters, string $format, string $baseName): never
{
    match ($format) {
        'xlsx' => report_download_xlsx($dataset, $baseName . '.xlsx'),
        'docx' => report_download_docx($dataset, $filters, $baseName . '.docx'),
        'pdf' => report_download_pdf($dataset, $filters, $baseName . '.pdf'),
        default => report_download_csv($dataset, $baseName . '.csv'),
    };
}

function report_download_headers(string $contentType, string $filename): void
{
    header('Content-Type: ' . $contentType);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
}

function report_export_matrix(array $dataset): array
{
    $matrix = [array_values($dataset['columns'])];
    foreach ($dataset['rows'] as $row) {
        $cells = [];
        foreach (array_keys($dataset['columns']) as $key) {
            $cells[] = report_display_value($key, $row[$key] ?? null);
        }
        $matrix[] = $cells;
    }
    return $matrix;
}

function report_download_csv(array $dataset, string $filename): never
{
    report_download_headers('text/csv; charset=UTF-8', $filename);
    $output = fopen('php://output', 'wb');
    if ($output === false) throw new RuntimeException('The CSV report could not be created.');
    fwrite($output, "\xEF\xBB\xBF");
    foreach (report_export_matrix($dataset) as $row) {
        fputcsv($output, array_map('report_csv_cell', $row));
    }
    fclose($output);
    exit;
}

function report_xml(mixed $value): string
{
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $value) ?? '';
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function report_column_name(int $index): string
{
    $name = '';
    do {
        $name = chr(65 + ($index % 26)) . $name;
        $index = intdiv($index, 26) - 1;
    } while ($index >= 0);
    return $name;
}

function report_temp_archive(string $extension): array
{
    if (!class_exists(ZipArchive::class)) throw new RuntimeException('ZIP support is required for Office report downloads.');
    $path = tempnam(sys_get_temp_dir(), 'qadocs-report-');
    if ($path === false) throw new RuntimeException('Temporary report storage could not be prepared.');
    $target = $path . $extension;
    if (!rename($path, $target)) throw new RuntimeException('Temporary report storage could not be initialized.');
    $zip = new ZipArchive();
    if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        @unlink($target);
        throw new RuntimeException('The Office report archive could not be created.');
    }
    return [$zip, $target];
}

function report_download_xlsx(array $dataset, string $filename): never
{
    [$zip, $path] = report_temp_archive('.xlsx');
    $rowsXml = '';
    foreach (report_export_matrix($dataset) as $rowIndex => $row) {
        $cells = '';
        foreach ($row as $columnIndex => $value) {
            $reference = report_column_name($columnIndex) . ($rowIndex + 1);
            $style = $rowIndex === 0 ? ' s="1"' : '';
            $cells .= '<c r="' . $reference . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . report_xml($value) . '</t></is></c>';
        }
        $rowsXml .= '<row r="' . ($rowIndex + 1) . '">' . $cells . '</row>';
    }
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $rowsXml . '</sheetData></worksheet>';
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF146B45"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs></styleSheet>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $zip->close();
    report_download_headers('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $filename);
    readfile($path);
    @unlink($path);
    exit;
}

function report_docx_cell(string $value, bool $heading = false): string
{
    $properties = $heading ? '<w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr>' : '';
    $shade = $heading ? '<w:tcPr><w:shd w:fill="146B45"/></w:tcPr>' : '<w:tcPr/>';
    return '<w:tc>' . $shade . '<w:p><w:r>' . $properties . '<w:t xml:space="preserve">' . report_xml($value) . '</w:t></w:r></w:p></w:tc>';
}

function report_download_docx(array $dataset, array $filters, string $filename): never
{
    [$zip, $path] = report_temp_archive('.docx');
    $tableRows = '';
    foreach (report_export_matrix($dataset) as $rowIndex => $row) {
        $cells = '';
        foreach ($row as $value) $cells .= report_docx_cell((string) $value, $rowIndex === 0);
        $tableRows .= '<w:tr>' . $cells . '</w:tr>';
    }
    $title = report_xml($dataset['title']);
    $period = report_xml('Period: ' . $filters['dateFrom'] . ' to ' . $filters['dateTo'] . ' | Generated: ' . date('M j, Y g:i A'));
    $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:rPr><w:b/><w:sz w:val="32"/></w:rPr><w:t>' . $title . '</w:t></w:r></w:p><w:p><w:r><w:t>' . $period . '</w:t></w:r></w:p><w:tbl><w:tblPr><w:tblBorders><w:top w:val="single" w:sz="4"/><w:left w:val="single" w:sz="4"/><w:bottom w:val="single" w:sz="4"/><w:right w:val="single" w:sz="4"/><w:insideH w:val="single" w:sz="4"/><w:insideV w:val="single" w:sz="4"/></w:tblBorders></w:tblPr>' . $tableRows . '</w:tbl><w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/><w:pgMar w:top="720" w:right="720" w:bottom="720" w:left="720"/></w:sectPr></w:body></w:document>';
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
    $zip->addFromString('word/document.xml', $document);
    $zip->close();
    report_download_headers('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $filename);
    readfile($path);
    @unlink($path);
    exit;
}

function report_pdf_escape(string $value): string
{
    $value = preg_replace('/\s+/u', ' ', trim($value)) ?? '';
    $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value);
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $encoded === false ? '' : $encoded);
}

function report_download_pdf(array $dataset, array $filters, string $filename): never
{
    $lines = [$dataset['title'], 'Period: ' . $filters['dateFrom'] . ' to ' . $filters['dateTo'] . ' | Generated: ' . date('M j, Y g:i A'), ''];
    foreach (report_export_matrix($dataset) as $rowIndex => $row) {
        $line = implode(' | ', array_map(static fn($value) => mb_strimwidth((string) $value, 0, 24, '...', 'UTF-8'), $row));
        foreach (explode("\n", wordwrap($line, 150, "\n", true)) as $wrapped) $lines[] = $wrapped;
        if ($rowIndex === 0) $lines[] = str_repeat('-', 150);
    }
    if (count($lines) === 5) $lines[] = 'No records matched the selected filters.';
    $pages = array_chunk($lines, 45);
    $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
    $pageIds = [];
    $nextId = 4;
    foreach ($pages as $pageNumber => $pageLines) {
        $pageId = $nextId++; $contentId = $nextId++; $pageIds[] = $pageId;
        $content = "BT\n/F1 8 Tf\n30 565 Td\n11 TL\n";
        foreach ($pageLines as $line) $content .= '(' . report_pdf_escape($line) . ") Tj\nT*\n";
        $content .= '(Page ' . ($pageNumber + 1) . ' of ' . count($pages) . ") Tj\nET";
        $objects[$contentId] = '<< /Length ' . strlen($content) . ">>\nstream\n" . $content . "\nendstream";
        $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . $contentId . ' 0 R >>';
    }
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', array_map(static fn($id) => $id . ' 0 R', $pageIds)) . '] /Count ' . count($pageIds) . ' >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n"; $offsets = [0];
    foreach ($objects as $id => $object) { $offsets[$id] = strlen($pdf); $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n"; }
    $xref = strlen($pdf); $count = max(array_keys($objects)) + 1;
    $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
    for ($id = 1; $id < $count; $id++) $pdf .= sprintf('%010d 00000 n ', $offsets[$id]) . "\n";
    $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    report_download_headers('application/pdf', $filename);
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}
