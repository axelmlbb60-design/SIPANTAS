    </div> <!-- /container-fluid -->

    <footer class="mt-auto py-3 px-4 border-top bg-white text-muted small d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <strong>SIPANTAS</strong> &copy; <?= date('Y') ?> <?= htmlspecialchars($adminKelurahan ?? 'Kelurahan Laikang') ?>, <?= htmlspecialchars($adminKecamatan ?? 'Kecamatan Biringkanaya') ?>, Kota Makassar.
        </div>
        <div>
            <span>Sistem Pelayanan Administrasi Surat &amp; Antrean Berbasis Digital</span>
        </div>
    </footer>
</div> <!-- /#page-content-wrapper -->

<script>
function toggleSidebar(forceState) {
    var sidebar = document.getElementById('sidebar-wrapper');
    var backdrop = document.getElementById('sidebarBackdrop');
    if (!sidebar || !backdrop) return;
    if (typeof forceState === 'boolean') {
        sidebar.classList.toggle('show', forceState);
        backdrop.classList.toggle('show', forceState);
    } else {
        sidebar.classList.toggle('show');
        backdrop.classList.toggle('show');
    }
}
</script>
<!-- Bootstrap 5 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
