<section class="page-head narrow-head">
    <div><a class="back-link" href="<?= e(page_url('documents')) ?>">‹ Back to repository</a><p class="eyebrow">Document submission</p><h1>Add a controlled document</h1><p>Create the record and upload a draft. Office submissions are routed to the DCC before DCO review.</p></div>
</section>
<form class="form-layout" method="post" enctype="multipart/form-data" action="<?= e(url('index.php?action=create_document')) ?>">
    <?= csrf_field() ?>
    <section class="panel form-main">
        <div class="form-section"><div class="section-number">01</div><div><h2>Document identity</h2><p>Use the approved naming and coding convention.</p></div></div>
        <div class="form-grid two-col">
            <label>Document code <input name="code" placeholder="TAU-QP-001" required></label>
            <label>Category <select name="category" required><option value="">Select category</option><option value="quality_manual">Quality Manual</option><option value="procedure">Procedure</option><option value="form">Form / Template</option><option value="policy">Policy</option><option value="accreditation">Accreditation</option><option value="report">Report</option><option value="other">Other</option></select></label>
            <label class="full">Document title <input name="title" placeholder="Clear, official document title" required></label>
            <label class="full">Purpose and scope <textarea name="description" rows="4" placeholder="Briefly explain what this controlled document covers."></textarea></label>
        </div>
        <hr>
        <div class="form-section"><div class="section-number">02</div><div><h2>Ownership and control</h2><p>Set the responsible office, access level, and review schedule.</p></div></div>
        <div class="form-grid two-col">
            <label>Owner office <input name="office" value="<?= e(user()['office']) ?>" required></label>
            <label>Confidentiality <select name="confidentiality"><option value="internal">Internal — all authenticated users</option><option value="restricted">Restricted — assigned roles</option><option value="public">Public reference</option></select></label>
            <label>Initial version <input name="version" value="1.0" required></label>
            <label>Target review date <input type="date" name="review_date"></label>
        </div>
        <hr>
        <div class="form-section"><div class="section-number">03</div><div><h2>Initial file</h2><p>Optional. An office draft is routed first to its Document Control Coordinator.</p></div></div>
        <label class="upload-zone"><input type="file" name="document_file" accept=".pdf,.doc,.docx,.xls,.xlsx"><span class="upload-icon"><?= icon('upload', 28) ?></span><strong>Choose a document to upload</strong><small>PDF, Word, or Excel · Maximum 10 MB</small></label>
    </section>
    <aside class="form-aside"><div class="panel sticky-card"><p class="eyebrow">Before you submit</p><h3>Registration checklist</h3><ul class="check-list"><li>Code follows the university convention</li><li>Owner office is accountable for content</li><li>Access classification is appropriate</li><li>File contains no unresolved personal data</li></ul><button class="btn btn-primary btn-block" type="submit">Register document</button><a class="btn btn-ghost btn-block" href="<?= e(page_url('documents')) ?>">Cancel</a></div></aside>
</form>

