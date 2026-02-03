<?php
$page_title = 'Gestionare Taxe Cimitir';
require_once '../includes/header.php';
require_once '../includes/auth.php';

// Verifică permisiunile
if (!hasRole('admin') && !hasRole('protopop') && !hasRole('paroh') && !hasRole('cimitir')) {
    die("Acces interzis! Nu aveți permisiunile necesare pentru a accesa această pagină.");
}

// Filtrare după concesionar
$concesionar_filtru = isset($_GET['concesionar']) ? intval($_GET['concesionar']) : null;

// Procesare acțiuni
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add' || $action === 'edit') {
        $id_taxa = $_POST['id_taxa'] ?? null;
        $suma = floatval($_POST['suma']);
        $data_achitarii = $_POST['data_achitarii'];
        $observatii = sanitize($_POST['observatii']);
        $id_cesionar = intval($_POST['id_cesionar']);
        
        try {
            if ($action === 'add') {
                $stmt = $pdo->prepare("
                    INSERT INTO taxe_cmt (suma, data_achitarii, observatii, id_cesionar)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([$suma, $data_achitarii, $observatii, $id_cesionar]);
                $_SESSION['success_message'] = 'Taxa a fost adăugată cu succes!';
            } else {
                $stmt = $pdo->prepare("
                    UPDATE taxe_cmt SET suma = ?, data_achitarii = ?, observatii = ?, id_cesionar = ?
                    WHERE id_taxa = ?
                ");
                $stmt->execute([$suma, $data_achitarii, $observatii, $id_cesionar, $id_taxa]);
                $_SESSION['success_message'] = 'Taxa a fost actualizată cu succes!';
            }
        } catch (PDOException $e) {
            $_SESSION['error_message'] = 'Eroare la salvarea datelor: ' . $e->getMessage();
        }
        
        redirect('taxe_cimitir.php' . ($concesionar_filtru ? '?concesionar=' . $concesionar_filtru : ''));
    }
}

// Ștergere taxă
if (isset($_GET['delete'])) {
    $id_taxa = intval($_GET['delete']);
    
    try {
        $stmt = $pdo->prepare("DELETE FROM taxe_cmt WHERE id_taxa = ?");
        $stmt->execute([$id_taxa]);
        $_SESSION['success_message'] = 'Taxa a fost ștearsă cu succes!';
    } catch (PDOException $e) {
        $_SESSION['error_message'] = 'Eroare la ștergerea taxei: ' . $e->getMessage();
    }
    
    redirect('taxe_cimitir.php' . ($concesionar_filtru ? '?concesionar=' . $concesionar_filtru : ''));
}

// Construiește query-ul pentru taxe
$where_clause = '';
$params = [];

if ($concesionar_filtru) {
    $where_clause = 'WHERE t.id_cesionar = ?';
    $params[] = $concesionar_filtru;
} elseif (hasRole('paroh')) {
    $where_clause = 'WHERE p.id_parohie = ?';
    $params[] = $_SESSION['user_parohie'];
} elseif (hasRole('protopop')) {
    $where_clause = 'WHERE pa.id_proterie = ?';
    $params[] = $_SESSION['user_proterie'];
}

$stmt = $pdo->prepare("
    SELECT t.*, co.numele, co.prenumele, co.cnp, lc.zona, lc.rand, 
           c.nume_cimitir, p.nume_parohie
    FROM taxe_cmt t
    LEFT JOIN concesionari co ON t.id_cesionar = co.id_cesionar
    LEFT JOIN loc_cimitir lc ON co.id_loc = lc.id_loc
    LEFT JOIN cimitir c ON lc.id_cimitir = c.id_cimitir
    LEFT JOIN parohii p ON c.id_parohie = p.id_parohie
    LEFT JOIN parohii pa ON c.id_parohie = pa.id_parohie
    $where_clause
    ORDER BY t.data_achitarii DESC
");
$stmt->execute($params);
$taxe = $stmt->fetchAll();

// Obține lista concesionarilor accesibili
$concesionari_query = '';
$concesionari_params = [];

if (hasRole('paroh')) {
    $concesionari_query = 'WHERE p.id_parohie = ?';
    $concesionari_params[] = $_SESSION['user_parohie'];
} elseif (hasRole('protopop')) {
    $concesionari_query = 'WHERE p.id_proterie = ?';
    $concesionari_params[] = $_SESSION['user_proterie'];
}

$stmt = $pdo->prepare("
    SELECT co.*, lc.zona, lc.rand, c.nume_cimitir, p.nume_parohie
    FROM concesionari co
    LEFT JOIN loc_cimitir lc ON co.id_loc = lc.id_loc
    LEFT JOIN cimitir c ON lc.id_cimitir = c.id_cimitir
    LEFT JOIN parohii p ON c.id_parohie = p.id_parohie
    $concesionari_query
    ORDER BY co.numele, co.prenumele
");
$stmt->execute($concesionari_params);
$concesionari_accesibili = $stmt->fetchAll();

// Obține informații despre concesionarul filtrat
$concesionar_info = null;
if ($concesionar_filtru) {
    $stmt = $pdo->prepare("
        SELECT co.*, lc.zona, lc.rand, c.nume_cimitir, p.nume_parohie
        FROM concesionari co
        LEFT JOIN loc_cimitir lc ON co.id_loc = lc.id_loc
        LEFT JOIN cimitir c ON lc.id_cimitir = c.id_cimitir
        LEFT JOIN parohii p ON c.id_parohie = p.id_parohie
        WHERE co.id_cesionar = ?
    ");
    $stmt->execute([$concesionar_filtru]);
    $concesionar_info = $stmt->fetch();
}

// Calculează totaluri
$total_taxe = 0;
$total_anul_curent = 0;
$anul_curent = date('Y');

foreach ($taxe as $taxa) {
    $total_taxe += $taxa['suma'];
    if (date('Y', strtotime($taxa['data_achitarii'])) == $anul_curent) {
        $total_anul_curent += $taxa['suma'];
    }
}
?>

<div class="col-12">
    <div class="main-content p-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1 class="h3 mb-0">
                <i class="fas fa-money-bill me-2"></i>
                Gestionare Taxe Cimitir
                <?php if ($concesionar_info): ?>
                    <small class="text-muted">- <?php echo htmlspecialchars($concesionar_info['numele'] . ' ' . $concesionar_info['prenumele']); ?></small>
                <?php endif; ?>
            </h1>
            <div>
                <a href="concesionari.php" class="btn btn-secondary me-2">
                    <i class="fas fa-arrow-left me-2"></i>Înapoi la Concesionari
                </a>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#taxaModal">
                    <i class="fas fa-plus me-2"></i>Adaugă Taxă
                </button>
            </div>
        </div>
        
        <?php if ($concesionar_info): ?>
        <div class="alert alert-info mb-4">
            <i class="fas fa-info-circle me-2"></i>
            <strong>Concesionar:</strong> <?php echo htmlspecialchars($concesionar_info['numele'] . ' ' . $concesionar_info['prenumele']); ?> - 
            <strong>CNP:</strong> <?php echo htmlspecialchars($concesionar_info['cnp']); ?> - 
            <strong>Loc:</strong> <?php echo htmlspecialchars($concesionar_info['nume_cimitir'] . ' - Zona ' . $concesionar_info['zona'] . ', Rând ' . $concesionar_info['rand']); ?>
        </div>
        <?php endif; ?>
        
        <!-- Statistici -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card border-left-primary shadow h-100 py-2">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                    Total Taxe
                                </div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800">
                                    <?php echo number_format($total_taxe, 2); ?> RON
                                </div>
                            </div>
                            <div class="col-auto">
                                <i class="fas fa-coins fa-2x text-gray-300"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card border-left-success shadow h-100 py-2">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                    Anul <?php echo $anul_curent; ?>
                                </div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800">
                                    <?php echo number_format($total_anul_curent, 2); ?> RON
                                </div>
                            </div>
                            <div class="col-auto">
                                <i class="fas fa-calendar fa-2x text-gray-300"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card border-left-info shadow h-100 py-2">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                    Număr Taxe
                                </div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800">
                                    <?php echo count($taxe); ?>
                                </div>
                            </div>
                            <div class="col-auto">
                                <i class="fas fa-receipt fa-2x text-gray-300"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="card shadow">
            <div class="card-header">
                <h6 class="m-0 font-weight-bold">
                    <i class="fas fa-list me-2"></i>
                    Lista Taxelor de Cimitir
                </h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered data-table" width="100%" cellspacing="0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Concesionar</th>
                                <th>Locul</th>
                                <th>Suma (RON)</th>
                                <th>Data Achitării</th>
                                <th>Observații</th>
                                <th class="table-actions">Acțiuni</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($taxe as $taxa): ?>
                            <tr>
                                <td><?php echo $taxa['id_taxa']; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($taxa['numele'] . ' ' . $taxa['prenumele']); ?></strong>
                                    <br><small class="text-muted">CNP: <?php echo htmlspecialchars($taxa['cnp']); ?></small>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($taxa['nume_cimitir']); ?></strong>
                                    <br><small class="text-muted">
                                        Zona <?php echo htmlspecialchars($taxa['zona']); ?>, 
                                        Rând <?php echo htmlspecialchars($taxa['rand']); ?>
                                    </small>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($taxa['nume_parohie']); ?></small>
                                </td>
                                <td>
                                    <strong class="text-success"><?php echo number_format($taxa['suma'], 2); ?> RON</strong>
                                </td>
                                <td>
                                    <?php if (!empty($taxa['data_achitarii'])): ?>
                                        <?php echo date('d.m.Y', strtotime($taxa['data_achitarii'])); ?>
                                        <br><small class="text-muted">
                                            <?php 
                                            $anul_taxa = date('Y', strtotime($taxa['data_achitarii']));
                                            echo $anul_taxa == $anul_curent ? 'Anul curent' : 'Anul ' . $anul_taxa;
                                            ?>
                                        </small>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($taxa['observatii'])): ?>
                                        <?php echo htmlspecialchars(substr($taxa['observatii'], 0, 50)); ?>
                                        <?php if (strlen($taxa['observatii']) > 50): ?>...<?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="table-actions">
                                    <button type="button" class="btn btn-sm btn-info" 
                                            onclick="editTaxa(<?php echo htmlspecialchars(json_encode($taxa)); ?>)">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="?delete=<?php echo $taxa['id_taxa']; ?><?php echo $concesionar_filtru ? '&concesionar=' . $concesionar_filtru : ''; ?>" 
                                       class="btn btn-sm btn-danger"
                                       onclick="return confirmDelete(this.href, 'Sunteți sigur că doriți să ștergeți această taxă?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal pentru adăugare/editare taxă -->
<div class="modal fade" id="taxaModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="taxaModalTitle">
                    <i class="fas fa-money-bill me-2"></i>
                    Adaugă Taxă Cimitir
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="taxaForm" method="POST" class="needs-validation" novalidate>
                <div class="modal-body">
                    <input type="hidden" name="action" id="formAction" value="add">
                    <input type="hidden" name="id_taxa" id="taxaId">
                    
                    <div class="mb-3">
                        <label for="id_cesionar" class="form-label">Concesionar *</label>
                        <select class="form-select" name="id_cesionar" id="id_cesionar" required>
                            <option value="">Selectați concesionarul</option>
                            <?php foreach ($concesionari_accesibili as $concesionar): ?>
                                <option value="<?php echo $concesionar['id_cesionar']; ?>" 
                                        <?php echo ($concesionar_filtru == $concesionar['id_cesionar']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($concesionar['numele'] . ' ' . $concesionar['prenumele'] . ' - ' . $concesionar['nume_cimitir'] . ' (Zona ' . $concesionar['zona'] . ', Rând ' . $concesionar['rand'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Vă rugăm să selectați concesionarul.</div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="suma" class="form-label">Suma (RON) *</label>
                            <input type="number" class="form-control" name="suma" id="suma" step="0.01" min="0" required>
                            <div class="invalid-feedback">Vă rugăm să introduceți suma.</div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="data_achitarii" class="form-label">Data Achitării *</label>
                            <input type="date" class="form-control" name="data_achitarii" id="data_achitarii" 
                                   value="<?php echo date('Y-m-d'); ?>" required>
                            <div class="invalid-feedback">Vă rugăm să introduceți data achitării.</div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="observatii" class="form-label">Observații</label>
                        <textarea class="form-control" name="observatii" id="observatii" rows="3" 
                                  placeholder="Detalii despre taxă, perioada acoperită, etc."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Anulează</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Salvează
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.border-left-primary {
    border-left: 4px solid #4e73df !important;
}

.border-left-success {
    border-left: 4px solid #1cc88a !important;
}

.border-left-info {
    border-left: 4px solid #36b9cc !important;
}

.text-xs {
    font-size: 0.7rem;
}
</style>

<script>
function editTaxa(taxa) {
    document.getElementById('taxaModalTitle').innerHTML = '<i class="fas fa-edit me-2"></i>Editează Taxă Cimitir';
    document.getElementById('formAction').value = 'edit';
    document.getElementById('taxaId').value = taxa.id_taxa;
    document.getElementById('id_cesionar').value = taxa.id_cesionar || '';
    document.getElementById('suma').value = taxa.suma || '';
    document.getElementById('data_achitarii').value = taxa.data_achitarii || '';
    document.getElementById('observatii').value = taxa.observatii || '';
    
    new bootstrap.Modal(document.getElementById('taxaModal')).show();
}

// Reset form când se închide modalul
document.getElementById('taxaModal').addEventListener('hidden.bs.modal', function () {
    document.getElementById('taxaForm').reset();
    document.getElementById('taxaForm').classList.remove('was-validated');
    document.getElementById('taxaModalTitle').innerHTML = '<i class="fas fa-money-bill me-2"></i>Adaugă Taxă Cimitir';
    document.getElementById('formAction').value = 'add';
    document.getElementById('taxaId').value = '';
    document.getElementById('data_achitarii').value = '<?php echo date('Y-m-d'); ?>';
    
    // Păstrează filtrul de concesionar dacă există
    <?php if ($concesionar_filtru): ?>
    document.getElementById('id_cesionar').value = '<?php echo $concesionar_filtru; ?>';
    <?php endif; ?>
});
</script>

<?php require_once '../includes/footer.php'; ?>