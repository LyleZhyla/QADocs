        </main>
    </div>
</div>
<div class="sidebar-backdrop" data-sidebar-toggle></div>
<div class="command-palette" id="command-palette" hidden>
    <div class="command-dialog">
        <div class="command-input"><?= icon('search') ?><input type="search" placeholder="Search documents..." autocomplete="off"><button type="button" data-close-command>Esc</button></div>
        <div class="command-results"><p>Start typing to search the controlled repository.</p></div>
    </div>
</div>
<script>window.QADOCS = {baseUrl: <?= json_encode(url()) ?>};</script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>

