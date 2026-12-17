<?php

declare(strict_types=1);

function db(): PDO
{
    static $connection = null;
    global $config;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $db = $config['db'];
    $ports = [(int) $db['port']];
    if (!$db['port_explicit']) {
        foreach ([3306, 3307] as $fallbackPort) {
            if (!in_array($fallbackPort, $ports, true)) {
                $ports[] = $fallbackPort;
            }
        }
    }

    $lastException = null;
    foreach ($ports as $port) {
        try {
            $serverDsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], $port);
            $candidate = new PDO($serverDsn, $db['user'], $db['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $exception) {
            $lastException = $exception;
            continue;
        }

        prepare_database($candidate, $db);
        $config['db']['port'] = $port;
        return $connection = $candidate;
    }

    throw $lastException ?? new RuntimeException('MySQL is not available.');
}

function prepare_database(PDO $connection, array $db): void
{
    $databaseName = (string) $db['name'];
    if (!preg_match('/^[A-Za-z0-9_]+$/', $databaseName)) {
        throw new RuntimeException('DB_NAME may contain only letters, numbers, and underscores.');
    }

    if ($db['auto_setup']) {
        $connection->exec("CREATE DATABASE IF NOT EXISTS `{$databaseName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }
    $connection->exec("USE `{$databaseName}`");

    $tableCount = qadocs_table_count($connection);
    if ($tableCount === 8) {
        migrate_workflow_schema($connection);
        return;
    }
    if (!$db['auto_setup']) {
        throw new RuntimeException('The QA-Docs database has not been initialized.');
    }
    if ($tableCount !== 0) {
        throw new RuntimeException('The QA-Docs database is incomplete. Use the manual recovery installer to repair it.');
    }

    $lockAcquired = (int) $connection->query("SELECT GET_LOCK('qadocs_first_run_setup', 15)")->fetchColumn() === 1;
    if (!$lockAcquired) {
        throw new RuntimeException('The first-run database setup is busy. Refresh the page in a few seconds.');
    }

    try {
        $tableCount = qadocs_table_count($connection);
        if ($tableCount === 0) {
            $schemaPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql';
            $schema = file_get_contents($schemaPath);
            if ($schema === false || trim($schema) === '') {
                throw new RuntimeException('The database schema could not be read.');
            }
            $connection->exec($schema);
            migrate_workflow_schema($connection);
        } elseif ($tableCount !== 8) {
            throw new RuntimeException('The QA-Docs database is incomplete. Use the manual recovery installer to repair it.');
        }
    } finally {
        $connection->query("SELECT RELEASE_LOCK('qadocs_first_run_setup')");
    }
}

/** Keep existing installations current without destroying user data. */
function migrate_workflow_schema(PDO $connection): void
{
    $roleType = (string) $connection->query("SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'role'")->fetchColumn();
    if (!str_contains($roleType, 'qa_director')) {
        $connection->exec("ALTER TABLE users MODIFY role ENUM('admin','qa_director','dco','dcc','office') NOT NULL DEFAULT 'office'");
    }

    $statusType = (string) $connection->query("SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'documents' AND column_name = 'status'")->fetchColumn();
    if (!str_contains($statusType, 'for_dcc_review')) {
        $connection->exec("ALTER TABLE documents MODIFY status ENUM('draft','under_review','changes_requested','approved','active','superseded','for_dcc_review','returned_by_dcc','for_dco_review','under_dco_review','for_revision','resubmitted','endorsed_to_qa_director','under_final_review','returned_by_qa_director','rejected','approved_for_printing','released','archived') NOT NULL DEFAULT 'draft'");
        $connection->exec("UPDATE documents SET status = CASE status WHEN 'under_review' THEN 'for_dco_review' WHEN 'changes_requested' THEN 'for_revision' WHEN 'approved' THEN 'approved_for_printing' WHEN 'active' THEN 'released' WHEN 'superseded' THEN 'archived' ELSE status END");
        $connection->exec("ALTER TABLE documents MODIFY status ENUM('draft','for_dcc_review','returned_by_dcc','for_dco_review','under_dco_review','for_revision','resubmitted','endorsed_to_qa_director','under_final_review','returned_by_qa_director','rejected','approved_for_printing','released','archived') NOT NULL DEFAULT 'draft'");
    }

    foreach (['released_at' => 'DATETIME NULL', 'archived_at' => 'DATETIME NULL'] as $column => $definition) {
        if (!database_column_exists($connection, 'documents', $column)) {
            $connection->exec("ALTER TABLE documents ADD {$column} {$definition}");
        }
    }
    if (!database_column_exists($connection, 'document_versions', 'is_locked')) {
        $connection->exec('ALTER TABLE document_versions ADD is_locked TINYINT(1) NOT NULL DEFAULT 0');
    }

    $connection->exec("CREATE TABLE IF NOT EXISTS approvals (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, document_id BIGINT UNSIGNED NOT NULL,
        document_version_id BIGINT UNSIGNED NOT NULL, submission_id BIGINT UNSIGNED NULL,
        approver_id BIGINT UNSIGNED NOT NULL, approval_level ENUM('FINAL_APPROVAL') NOT NULL DEFAULT 'FINAL_APPROVAL',
        decision ENUM('APPROVED','RETURNED','REJECTED') NOT NULL, remarks TEXT NULL,
        decided_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_approval_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
        CONSTRAINT fk_approval_version FOREIGN KEY (document_version_id) REFERENCES document_versions(id),
        CONSTRAINT fk_approval_user FOREIGN KEY (approver_id) REFERENCES users(id),
        INDEX idx_approval_document (document_id, decided_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $connection->exec("CREATE TABLE IF NOT EXISTS document_status_history (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, document_id BIGINT UNSIGNED NOT NULL,
        document_version_id BIGINT UNSIGNED NULL, from_status VARCHAR(40) NULL, to_status VARCHAR(40) NOT NULL,
        changed_by BIGINT UNSIGNED NOT NULL, remarks TEXT NULL, changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_history_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
        CONSTRAINT fk_history_version FOREIGN KEY (document_version_id) REFERENCES document_versions(id) ON DELETE SET NULL,
        CONSTRAINT fk_history_user FOREIGN KEY (changed_by) REFERENCES users(id),
        INDEX idx_history_document (document_id, changed_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $connection->exec("CREATE TABLE IF NOT EXISTS notifications (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
        document_id BIGINT UNSIGNED NULL, message VARCHAR(255) NOT NULL, read_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_notification_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
        INDEX idx_notification_user (user_id, read_at, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $check = $connection->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $check->execute(['qa.director@tau.edu.ph']);
    if (!$check->fetchColumn()) {
        $hash = '$2y$10$mmPNyLF/Bani4Y69GzBzIOBu5LiwS98OBzwnbkFA2LR2us3/DS0Fm';
        $connection->prepare("INSERT INTO users (name,email,password,role,office,avatar_color) VALUES ('QA Director', ?, ?, 'qa_director', 'Quality Assurance Office', '#9D174D')")
            ->execute(['qa.director@tau.edu.ph', $hash]);
    }

    seed_report_samples($connection);
}

/** Add a coherent, idempotent demo dataset so every report type has presentation records. */
function seed_report_samples(PDO $connection): void
{
    $marker = $connection->prepare('SELECT 1 FROM documents WHERE code = ? LIMIT 1');
    $marker->execute(['DEMO-HR-001']);
    if ($marker->fetchColumn()) return;

    $hash = '$2y$10$mmPNyLF/Bani4Y69GzBzIOBu5LiwS98OBzwnbkFA2LR2us3/DS0Fm';
    $connection->beginTransaction();
    try {
        $userInsert = $connection->prepare('INSERT IGNORE INTO users (name,email,password,role,office,avatar_color,last_login_at,created_at) VALUES (?,?,?,?,?,?,?,?)');
        $sampleUsers = [
            ['Maria Santos','hr.qadocs@tau.edu.ph','office','Human Resource Management Office','#B45309','-2 days','-150 days'],
            ['Jose Reyes','registrar.dcc@tau.edu.ph','dcc','Office of the University Registrar','#0369A1','-1 day','-210 days'],
            ['Angela Cruz','planning.qadocs@tau.edu.ph','office','Planning and Development Office','#7C3AED','-4 days','-190 days'],
            ['Ramon Garcia','library.qadocs@tau.edu.ph','office','University Library','#BE123C','-12 days','-120 days'],
            ['Liza Mendoza','ict.qadocs@tau.edu.ph','office','Information and Communications Technology Office','#047857',null,'-60 days'],
        ];
        foreach ($sampleUsers as [$name,$email,$role,$office,$color,$lastLogin,$created]) {
            $userInsert->execute([$name,$email,$hash,$role,$office,$color,$lastLogin ? date('Y-m-d H:i:s', strtotime($lastLogin)) : null,date('Y-m-d H:i:s', strtotime($created))]);
        }

        $users = [];
        foreach ($connection->query('SELECT id,email FROM users')->fetchAll() as $row) $users[$row['email']] = (int) $row['id'];
        $dco = $users['qa.dco@tau.edu.ph'];
        $director = $users['qa.director@tau.edu.ph'];
        $admin = $users['qa.admin@tau.edu.ph'];

        $documentInsert = $connection->prepare('INSERT INTO documents (code,title,category,office,description,current_version,status,confidentiality,owner_id,reviewer_id,effective_date,review_date,approved_at,released_at,archived_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $samples = [
            ['DEMO-HR-001','Employee Onboarding Procedure','procedure','Human Resource Management Office','Sample released procedure for report demonstrations.','2.0','released','internal','hr.qadocs@tau.edu.ph','-120 days','+120 days','-78 days','-75 days',null,'-140 days','-75 days'],
            ['DEMO-REG-002','Student Records Retention Schedule','policy','Office of the University Registrar','Sample document currently under DCO review.','1.2','under_dco_review','restricted','registrar.dcc@tau.edu.ph',null,'+20 days',null,null,null,'-48 days','-8 days'],
            ['DEMO-PLAN-003','Strategic Plan Monitoring Matrix','report','Planning and Development Office','Sample matrix endorsed for final review.','3.0','endorsed_to_qa_director','internal','planning.qadocs@tau.edu.ph',null,'+35 days',null,null,null,'-62 days','-3 days'],
            ['DEMO-LIB-004','Library Resource Acquisition Form','form','University Library','Sample form returned for office corrections.','1.1','returned_by_dcc','internal','library.qadocs@tau.edu.ph',null,'+12 days',null,null,null,'-35 days','-10 days'],
            ['DEMO-ICT-005','Information Security Guidelines','policy','Information and Communications Technology Office','Sample retired controlled document.','2.4','archived','restricted','ict.qadocs@tau.edu.ph','-400 days','-5 days','-390 days','-385 days','-25 days','-520 days','-25 days'],
            ['DEMO-CAF-006','Laboratory Inspection Checklist','form','College of Agriculture and Forestry','Sample rejected submission for decision reporting.','1.0','rejected','internal','caf.qadocs@tau.edu.ph',null,'-15 days',null,null,null,'-70 days','-28 days'],
            ['DEMO-QA-007','Corrective Action Management Procedure','procedure','Quality Assurance Office','Sample approved document awaiting release.','2.1','approved_for_printing','internal','qa.admin@tau.edu.ph','-2 days','+180 days','-2 days',null,null,'-95 days','-2 days'],
            ['DEMO-HR-008','Training Needs Analysis Form','form','Human Resource Management Office','Sample overdue document currently for revision.','1.3','for_revision','internal','hr.qadocs@tau.edu.ph',null,'-20 days',null,null,null,'-85 days','-18 days'],
            ['DEMO-REG-009','Request for Student Credentials','form','Office of the University Registrar','Sample draft document.','1.0','draft','public','registrar.dcc@tau.edu.ph',null,'+60 days',null,null,null,'-6 days','-6 days'],
            ['DEMO-PLAN-010','Risk and Opportunity Register','accreditation','Planning and Development Office','Sample released planning register.','4.0','released','internal','planning.qadocs@tau.edu.ph','-45 days','+300 days','-42 days','-40 days',null,'-110 days','-40 days'],
        ];
        foreach ($samples as $d) {
            [$code,$title,$category,$office,$description,$version,$status,$confidentiality,$ownerEmail,$effective,$review,$approved,$released,$archived,$created,$updated] = $d;
            $documentInsert->execute([$code,$title,$category,$office,$description,$version,$status,$confidentiality,$users[$ownerEmail],$dco,$effective ? date('Y-m-d',strtotime($effective)) : null,$review ? date('Y-m-d',strtotime($review)) : null,$approved ? date('Y-m-d H:i:s',strtotime($approved)) : null,$released ? date('Y-m-d H:i:s',strtotime($released)) : null,$archived ? date('Y-m-d H:i:s',strtotime($archived)) : null,date('Y-m-d H:i:s',strtotime($created)),date('Y-m-d H:i:s',strtotime($updated))]);
        }

        $documents = [];
        $placeholders = implode(',', array_fill(0, count($samples), '?'));
        $codes = array_column($samples, 0);
        $documentLookup = $connection->prepare("SELECT id,code,current_version,owner_id,created_at FROM documents WHERE code IN ({$placeholders})");
        $documentLookup->execute($codes);
        foreach ($documentLookup->fetchAll() as $row) $documents[$row['code']] = $row;

        $versionInsert = $connection->prepare('INSERT INTO document_versions (document_id,version,file_name,stored_name,mime_type,file_size,change_summary,is_locked,uploaded_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
        foreach ($samples as $index => $d) {
            $doc = $documents[$d[0]];
            $locked = in_array($d[6], ['released','approved_for_printing','archived'], true) ? 1 : 0;
            $versionInsert->execute([$doc['id'],$d[5],str_replace(' ','_',strtolower($d[1])).'.pdf','demo/report-sample-'.($index+1).'.pdf','application/pdf',120000+($index*17000),'Sample revision prepared for report and workflow demonstrations.',$locked,$doc['owner_id'],date('Y-m-d H:i:s',strtotime($d[14].' +2 days'))]);
        }

        $versions = [];
        $versionLookup = $connection->prepare("SELECT v.id,d.code FROM document_versions v JOIN documents d ON d.id=v.document_id WHERE d.code IN ({$placeholders})");
        $versionLookup->execute($codes);
        foreach ($versionLookup->fetchAll() as $row) $versions[$row['code']] = (int) $row['id'];

        $historyInsert = $connection->prepare('INSERT INTO document_status_history (document_id,document_version_id,from_status,to_status,changed_by,remarks,changed_at) VALUES (?,?,?,?,?,?,?)');
        $histories = [
            ['DEMO-HR-001',null,'for_dcc_review',$users['registrar.dcc@tau.edu.ph'],'Office review completed.','-110 days'],['DEMO-HR-001','for_dcc_review','for_dco_review',$dco,'Forwarded for control review.','-100 days'],['DEMO-HR-001','for_dco_review','endorsed_to_qa_director',$dco,'Compliant and endorsed.','-85 days'],['DEMO-HR-001','endorsed_to_qa_director','approved_for_printing',$director,'Approved for implementation.','-78 days'],['DEMO-HR-001','approved_for_printing','released',$dco,'Official copy released.','-75 days'],
            ['DEMO-REG-002',null,'for_dcc_review',$users['registrar.dcc@tau.edu.ph'],'Initial office review.','-44 days'],['DEMO-REG-002','for_dcc_review','for_dco_review',$users['registrar.dcc@tau.edu.ph'],'Submitted to DCO.','-15 days'],['DEMO-REG-002','for_dco_review','under_dco_review',$dco,'Control review started.','-8 days'],
            ['DEMO-PLAN-003',null,'for_dco_review',$dco,'Received for review.','-30 days'],['DEMO-PLAN-003','under_dco_review','endorsed_to_qa_director',$dco,'Endorsed for final decision.','-3 days'],
            ['DEMO-ICT-005','released','archived',$dco,'Superseded by current ICT security standard.','-25 days'],
            ['DEMO-CAF-006','under_dco_review','rejected',$dco,'Required evidence was not provided.','-28 days'],
            ['DEMO-QA-007','endorsed_to_qa_director','approved_for_printing',$director,'Approved for printing.','-2 days'],
            ['DEMO-HR-008','under_dco_review','for_revision',$dco,'Update competency indicators.','-18 days'],
            ['DEMO-PLAN-010','endorsed_to_qa_director','approved_for_printing',$director,'Approved planning register.','-42 days'],['DEMO-PLAN-010','approved_for_printing','released',$dco,'Released controlled copy.','-40 days'],
        ];
        foreach ($histories as [$code,$from,$to,$actor,$remarks,$when]) $historyInsert->execute([$documents[$code]['id'],$versions[$code],$from,$to,$actor,$remarks,date('Y-m-d H:i:s',strtotime($when))]);

        $approvalInsert = $connection->prepare("INSERT INTO approvals (document_id,document_version_id,approver_id,approval_level,decision,remarks,decided_at) VALUES (?,?,?,'FINAL_APPROVAL',?,?,?)");
        foreach ([
            ['DEMO-HR-001','APPROVED','Approved for university implementation.','-78 days'],
            ['DEMO-QA-007','APPROVED','Approved with no further revisions.','-2 days'],
            ['DEMO-CAF-006','REJECTED','Resubmit with completed inspection evidence.','-28 days'],
            ['DEMO-HR-008','RETURNED','Revise the competency and evaluation fields.','-18 days'],
            ['DEMO-PLAN-010','APPROVED','Approved as the official risk register.','-42 days'],
        ] as [$code,$decision,$remarks,$when]) $approvalInsert->execute([$documents[$code]['id'],$versions[$code],$director,$decision,$remarks,date('Y-m-d H:i:s',strtotime($when))]);

        $requestInsert = $connection->prepare('INSERT INTO template_requests (request_number,document_id,requester_id,purpose,needed_by,status,processed_by,processed_at,response_note,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $requestSamples = [
            ['DEMO-TR-001','DEMO-LIB-004','library.qadocs@tau.edu.ph','Update the acquisitions workflow.','pending',null,'-4 days'],
            ['DEMO-TR-002','DEMO-HR-008','hr.qadocs@tau.edu.ph','Conduct the annual training needs assessment.','approved','Approved for controlled editing.','-16 days'],
            ['DEMO-TR-003','DEMO-REG-009','registrar.dcc@tau.edu.ph','Pilot the revised credentials request.','released','Editable copy released to the registrar.','-25 days'],
            ['DEMO-TR-004','DEMO-CAF-006','caf.qadocs@tau.edu.ph','Prepare a laboratory inspection activity.','rejected','Use the currently released inspection form.','-12 days'],
            ['DEMO-TR-005','DEMO-PLAN-003','planning.qadocs@tau.edu.ph','Quarterly monitoring consolidation.','completed','Completed and returned to document control.','-38 days'],
        ];
        foreach ($requestSamples as [$number,$code,$requester,$purpose,$status,$note,$created]) {
            $processed = $status === 'pending' ? null : date('Y-m-d H:i:s',strtotime($created.' +2 days'));
            $requestInsert->execute([$number,$documents[$code]['id'],$users[$requester],$purpose,date('Y-m-d',strtotime('+14 days')),$status,$processed ? $dco : null,$processed,$note,date('Y-m-d H:i:s',strtotime($created))]);
        }

        $eventInsert = $connection->prepare('INSERT INTO qa_events (title,event_type,start_at,end_at,location,description,created_by,created_at) VALUES (?,?,?,?,?,?,?,?)');
        foreach ([
            ['[Sample] Internal Audit — Registrar','audit','+8 days','Office of the University Registrar','Sample scheduled internal audit.',$dco],
            ['[Sample] Document Review Workshop','review','+15 days','QA Conference Room','Cross-office controlled-document review.',$admin],
            ['[Sample] DCC Refresher Training','training','+22 days','ICT Training Room','Sample capability-building activity.',$dco],
            ['[Sample] Quarterly Submissions Due','deadline','+30 days',null,'Deadline for quarterly quality reports.',$admin],
            ['[Sample] Management Review Meeting','meeting','-7 days','Executive Conference Room','Completed management review meeting.',$director],
        ] as [$title,$type,$when,$location,$description,$creator]) {
            $start = date('Y-m-d 09:00:00',strtotime($when));
            $eventInsert->execute([$title,$type,$start,$type==='deadline'?null:date('Y-m-d 12:00:00',strtotime($when)),$location,$description,$creator,date('Y-m-d H:i:s',strtotime('-45 days'))]);
        }

        $logInsert = $connection->prepare('INSERT INTO activity_logs (user_id,action,subject_type,subject_id,description,created_at) VALUES (?,?,?,?,?,?)');
        foreach ([
            [$users['hr.qadocs@tau.edu.ph'],'uploaded','document',$documents['DEMO-HR-008']['id'],'uploaded sample Training Needs Analysis revision','-18 days'],
            [$dco,'reviewed','document',$documents['DEMO-REG-002']['id'],'started DCO review of Student Records Retention Schedule','-8 days'],
            [$director,'approved','document',$documents['DEMO-QA-007']['id'],'approved Corrective Action Management Procedure','-2 days'],
            [$users['planning.qadocs@tau.edu.ph'],'requested','template_request',null,'submitted a sample editable-template request','-38 days'],
            [$admin,'created','qa_event',null,'created sample Document Review Workshop activity','-45 days'],
        ] as [$actor,$action,$type,$subject,$description,$when]) $logInsert->execute([$actor,$action,$type,$subject,$description,date('Y-m-d H:i:s',strtotime($when))]);

        $connection->commit();
    } catch (Throwable $exception) {
        $connection->rollBack();
        throw $exception;
    }
}

function database_column_exists(PDO $connection, string $table, string $column): bool
{
    $stmt = $connection->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function qadocs_table_count(PDO $connection): int
{
    $tables = [
        'users', 'documents', 'document_versions', 'document_comments',
        'template_requests', 'quality_manual_sections', 'qa_events', 'activity_logs',
    ];
    $placeholders = implode(',', array_fill(0, count($tables), '?'));
    $statement = $connection->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ({$placeholders})");
    $statement->execute($tables);
    return (int) $statement->fetchColumn();
}

function db_available(): bool
{
    try {
        db()->query('SELECT 1');
        return true;
    } catch (Throwable) {
        return false;
    }
}

