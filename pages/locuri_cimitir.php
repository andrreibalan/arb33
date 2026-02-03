<?php
$page_title = 'Gestionare Locuri Cimitir';
require_once '../includes/header.php';
require_once '../includes/auth.php';

// Verifică permisiunile
if (!hasRole('admin') && !hasRole('protopop') && !hasRole('paroh') && !hasRole('cimitir')) {
    die("Acces interzis! Nu aveți permisiunile necesare pentru a accesa această pagină.");
}

// Filtrare după cimitir
$cimitir_filtru = isset($_GET['cimitir']) ? intval($_GET['cimitir']) : null;

// Procesare acțiuni
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add' || $action === 'edit') {
        $id_loc = $_POST['id_loc'] ?? null;
        $zona = sanitize($_POST['zona']);
        $rand = sanitize($_POST['rand']);
        $observatii = sanitize($_POST['observatii']);
        $id_cimitir = intval($_POST['id_cimitir']);
        
        try {
            if ($action === 'add') {
                $stmt = $pdo->prepare("
                    INSERT INTO loc_cimitir (zona, rand, observatii, id_cimitir)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([$zona, $rand, $observatii, $id_cimitir]);
                $_SESSION['success_message'] = 'Locul din cimitir a fost adăugat cu succes!';
            } else {
                $stmt = $pdo->prepare("
                    UPDATE loc_cimitir SET zona = ?, rand = ?, observatii = ?, id_cimitir = ?
                    WHERE id_loc = ?
                ");
                $stmt->execute([$zona, $rand, $observatii, $id_cimitir, $id_loc]);
                $_SESSION['success_message'] = 'Locul din cimitir a fost actualizat cu succes!';
            }
        } catch (PDOException $e) {
            $_SESSION['error_message'] = 'Eroare la salvarea datelor: ' . $e->getMessage();
        }
        
        redirect('locuri_cimitir.php' . ($cimitir_filtru ? '?cimitir=' . $cimitir_filtru : ''));
    }
}

// Ștergere loc cimitir
if (isset($_GET['delete'])) {
    $id_loc = intval($_GET['delete']);
    
    try {
        // Verifică dacă locul are concesionari asociați
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM concesionari WHERE id_loc = ?");
        $stmt->execute([$id_loc]);
        $count_concesionari = $stmt->fetchColumn();
        
        if ($count_concesionari > 0) {
            $_SESSION['error_message'] = 'Nu puteți șterge locul deoarece are concesionari asociați!';
        } else {
            $stmt = $pdo->prepare("DELETE FROM loc_cimitir WHERE id_loc = ?");
            $stmt->execute([$id_loc]);
            $_SESSION['success_message'] = 'Locul din cimitir a fost șters cu succes!';
        }
    } catch (PDOException $e) {
        $_SESSION['error_message'] = 'Eroare la ștergerea locului: ' . $e->getMessage();
    }
    
    redirect('locuri_cimitir.php' . ($cimitir_filtru ? '?cimitir=' . $cimitir_filtru : ''));
}

// Construiește query-ul pentru locurile din cimitir
$where_clause = '';
$params = [];

if ($cimitir_filtru) {
    $where_clause = 'WHERE lc.id_cimitir = ?';
    $params[] = $cimitir_filtru;
} elseif (hasRole('paroh')) {
    $where_clause = 'WHERE p.id_parohie = ?';
    $params[] = $_SESSION['user_parohie'];
} elseif (hasRole('protopop')) {
    $where_clause = 'WHERE pa.id_proterie = ?';
    $params[] = $_SESSION['user_proterie'];
}

$stmt = $pdo->prepare("
    SELECT lc.*, c.nume_cimitir, p.nume_parohie, COUNT(co.id_cesionar) as nr_concesionari
    FROM loc_cimitir lc
    LEFT JOIN cimitir c ON lc.id_cimitir = c.id_cimitir
    LEFT JOIN parohii p ON c.id_parohie = p.id_parohie
    LEFT JOIN parohii pa ON c.id_parohie = pa.id_parohie
    LEFT JOIN concesionari co ON lc.id_loc = co.id_loc
    $where_clause
    GROUP BY lc.id_loc
    ORDER BY c.nume_cimitir, lc.zona, lc.rand
");
$stmt->execute($params);
$locuri = $stmt->fetchAll();

// Obține lista cimitirelor accesibile
$cimitire_query = '';
$cimitire_params = [];

if (hasRole('paroh')) {
    $cimitire_query = 'WHERE c.id_parohie = ?';
    $cimitire_params[] = $_SESSION['user_parohie'];
} elseif (hasRole('protopop')) {
    $cimitire_query = 'WHERE p.id_proterie = ?';
    $cimitire_params[] = $_SESSION['user_proterie'];
}

$stmt = $pdo->prepare("
    SELECT c.*, p.nume_parohie
    FROM cimitir c
    LEFT JOIN parohii p ON c.id_parohie = p.id_parohie
    $cimitire_query
    ORDER BY c.nume_cimitir
");
$stmt->execute($cimitire_params);
$cimitire_accesibile = $stmt->fetchAll();

// Obține informații despre cimitirul filtrat
$cimitir_info = null;
if ($cimitir_filtru) {
    $stmt = $pdo->prepare("
        SELECT c.*, p.nume_parohie
        FROM cimitir c
        LEFT JOIN parohii p ON c.id_parohie = p.id_parohie
        WHERE c.id_cimitir = ?
    ");
    $stmt->execute([$cimitir_filtru]);
    $cimitir_info = $stmt->fetch();
}
?>

<div class="col-12">
    <div class="main-content p-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1 class="h3 mb-0">
                <i class="fas fa-map-marker-alt me-2"></i>
                Gestionare Locuri Cimitir
                <?php if ($cimitir_info): ?>
                    <small class="text-muted">- <?php echo htmlspecialchars($cimitir_info['nume_cimitir']); ?></small>
                <?php endif; ?>
            </h1>
            <div>
                <a href="cimitire.php" class="btn btn-secondary me-2">
                    <i class="fas fa-arrow-left me-2"></i>Înapoi la Cimitire
                </a>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#locModal">
                    <i class="fas fa-plus me-2"></i>Adaugă Loc
                </button>
            </div>
        </div>
        
        <?php if ($cimitir_info): ?>
        <div class="alert alert-info mb-4">
            <i class="fas fa-info-circle me-2"></i>
            <strong>Cimitir:</strong> <?php echo htmlspecialchars($cimitir_info['nume_cimitir']); ?> - 
            <strong>Parohia:</strong> <?php echo htmlspecialchars($cimitir_info['nume_parohie']); ?>
            <?php if (!empty($cimitir_info['adresa'])): ?>
                - <strong>Adresa:</strong> <?php echo htmlspecialchars($cimitir_info['adresa']); ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
        <!-- Filtru cimitir -->
        <?php if (!$cimitir_filtru && count($cimitire_accesibile) > 1): ?>
        <div class="card shadow mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-6">
                        <label for="cimitir" class="form-label">Filtrează după cimitir:</label>
                        <select name="cimitir" id="cimitir" class="form-select" onchange="this.form.submit()">
                            <option value="">Toate cimitirele</option>
                            <?php foreach ($cimitire_accesibile as $cimitir): ?>
                                <option value="<?php echo $cimitir['id_cimitir']; ?>" 
                                        <?php echo ($cimitir_filtru == $cimitir['id_cimitir']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cimitir['nume_cimitir'] . ' - ' . $cimitir['nume_parohie']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
        
        <div class="card shadow">
            <div class="card-header">
                <h6 class="m-0 font-weight-bold">
                    <i class="fas fa-list me-2"></i>
                    Lista Locurilor din Cimitir
                </h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered data-table" width="100%" cellspacing="0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Cimitir</th>
                                <th>Zona</th>
                                <th>Rând</th>
                                <th>Concesionari</th>
                                <th>Observații</th>
                                <th class="table-actions">Acțiuni</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($locuri as $loc): ?>
                            <tr>
                                <td><?php echo $loc['id_loc']; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($loc['nume_cimitir']); ?></strong>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($loc['nume_parohie']); ?></small>
                                </td>
                                <td>
                                    <?php if (!empty($loc['zona'])): ?>
                                        <span class="badge bg-primary"><?php echo htmlspecialchars($loc['zona']); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($loc['rand'])): ?>
                                        <span class="badge bg-secondary"><?php echo htmlspecialchars($loc['rand']); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($loc['nr_concesionari'] > 0): ?>
                                        <span class="badge bg-success"><?php echo $loc['nr_concesionari']; ?> concesionari</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning">Liber</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($loc['observatii'])): ?>
                                        <?php echo htmlspecialchars(substr($loc['observatii'], 0, 50)); ?>
                                        <?php if (strlen($loc['observatii']) > 50): ?>...<?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="table-actions">
                                    <a href="concesionari.php?loc=<?php echo $loc['id_loc']; ?>" 
                                       class="btn btn-sm btn-success" title="Vezi concesionarii">
                                        <i class="fas fa-users"></i>
                                    </a>
                                    <button type="button" class="btn btn-sm btn-info" 
                                            onclick="editLoc(<?php echo htmlspecialchars(json_encode($loc)); ?>)">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="?delete=<?php echo $loc['id_loc']; ?><?php echo $cimitir_filtru ? '&cimitir=' . $cimitir_filtru : ''; ?>" 
                                       class="btn btn-sm btn-danger"
                                       onclick="return confirmDelete(this.href, 'Sunteți sigur că doriți să ștergeți acest loc?')">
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

<!-- Modal pentru adăugare/editare loc -->
<div class="modal fade" id="locModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="locModalTitle">
                    <i class="fas fa-map-marker-alt me-2"></i>
                    Adaugă Loc în Cimitir
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="locForm" method="POST" class="needs-validation" novalidate>
                <div class="modal-body">
                    <input type="hidden" name="action" id="formAction" value="add">
                    <input type="hidden" name="id_loc" id="locId">
                    
                    <div class="mb-3">
                        <label for="id_cimitir" class="form-label">Cimitir *</label>
                        <select class="form-select" name="id_cimitir" id="id_cimitir" required>
                            <option value="">Selectați cimitirul</option>
                            <?php foreach ($cimitire_accesibile as $cimitir): ?>
                                <option value="<?php echo $cimitir['id_cimitir']; ?>" 
                                        <?php echo ($cimitir_filtru == $cimitir['id_cimitir']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cimitir['nume_cimitir'] . ' - ' . $cimitir['nume_parohie']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Vă rugăm să selectați cimitirul.</div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="zona" class="form-label">Zona</label>
                            <input type="text" class="form-control" name="zona" id="zona" 
                                   placeholder="ex: A, B, Centrală">
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="rand" class="form-label">Rând</label>
                            <input type="text" class="form-control" name="rand" id="rand" 
                                   placeholder="ex: 1, 2, 15">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="observatii" class="form-label">Observații</label>
                        <textarea class="form-control" name="observatii" id="observatii" rows="3" 
                                  placeholder="Detalii despre loc, stare, particularități..."></textarea>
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

<script>
function editLoc(loc) {
    document.getElementById('locModalTitle').innerHTML = '<i class="fas fa-edit me-2"></i>Editează Loc din Cimitir';
    document.getElementById('formAction').value = 'edit';
    document.getElementById('locId').value = loc.id_loc;
    document.getElementById('id_cimitir').value = loc.id_cimitir || '';
    document.getElementById('zona').value = loc.zona || '';
    document.getElementById('rand').value = loc.rand || '';
    document.getElementById('observatii').value = loc.observatii || '';
    
    new bootstrap.Modal(document.getElementById('locModal')).show();
}

// Reset form când se închide modalul
document.getElementById('locModal').addEventListener('hidden.bs.modal', function () {
    document.getElementById('locForm').reset();
    document.getElementById('locForm').classList.remove('was-validated');
    document.getElementById('locModalTitle').innerHTML = '<i class="fas fa-map-marker-alt me-2"></i>Adaugă Loc în Cimitir';
    document.getElementById('formAction').value = 'add';
    document.getElementById('locId').value = '';
    
    // Păstrează filtrul de cimitir dacă există
    <?php if ($cimitir_filtru): ?>
    document.getElementById('id_cimitir').value = '<?php echo $cimitir_filtru; ?>';
    <?php endif; ?>
});
</script>

<?php require_once '../includes/footer.php'; ?>