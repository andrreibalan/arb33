<?php
$page_title = 'Gestionare Concesionari';
require_once '../includes/header.php';
require_once '../includes/auth.php';

// Verifică permisiunile
if (!hasRole('admin') && !hasRole('protopop') && !hasRole('paroh') && !hasRole('cimitir')) {
    die("Acces interzis! Nu aveți permisiunile necesare pentru a accesa această pagină.");
}

// Filtrare după loc
$loc_filtru = isset($_GET['loc']) ? intval($_GET['loc']) : null;

// Procesare acțiuni
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add' || $action === 'edit') {
        $id_cesionar = $_POST['id_cesionar'] ?? null;
        $numele = sanitize($_POST['numele']);
        $prenumele = sanitize($_POST['prenumele']);
        $cnp = sanitize($_POST['cnp']);
        $adresa = sanitize($_POST['adresa']);
        $localitate = sanitize($_POST['localitate']);
        $judet = sanitize($_POST['judet']);
        $telefon = sanitize($_POST['telefon']);
        $email = sanitize($_POST['email']);
        $id_loc = intval($_POST['id_loc']);
        
        try {
            if ($action === 'add') {
                $stmt = $pdo->prepare("
                    INSERT INTO concesionari (numele, prenumele, cnp, adresa, localitate, 
                                            judet, telefon, email, id_loc)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$numele, $prenumele, $cnp, $adresa, $localitate, 
                              $judet, $telefon, $email, $id_loc]);
                $_SESSION['success_message'] = 'Concesionarul a fost adăugat cu succes!';
            } else {
                $stmt = $pdo->prepare("
                    UPDATE concesionari SET numele = ?, prenumele = ?, cnp = ?, adresa = ?, 
                                          localitate = ?, judet = ?, telefon = ?, email = ?, id_loc = ?
                    WHERE id_cesionar = ?
                ");
                $stmt->execute([$numele, $prenumele, $cnp, $adresa, $localitate, 
                              $judet, $telefon, $email, $id_loc, $id_cesionar]);
                $_SESSION['success_message'] = 'Concesionarul a fost actualizat cu succes!';
            }
        } catch (PDOException $e) {
            $_SESSION['error_message'] = 'Eroare la salvarea datelor: ' . $e->getMessage();
        }
        
        redirect('concesionari.php' . ($loc_filtru ? '?loc=' . $loc_filtru : ''));
    }
}

// Ștergere concesionar
if (isset($_GET['delete'])) {
    $id_cesionar = intval($_GET['delete']);
    
    try {
        $stmt = $pdo->prepare("DELETE FROM concesionari WHERE id_cesionar = ?");
        $stmt->execute([$id_cesionar]);
        $_SESSION['success_message'] = 'Concesionarul a fost șters cu succes!';
    } catch (PDOException $e) {
        $_SESSION['error_message'] = 'Eroare la ștergerea concesionarului: ' . $e->getMessage();
    }
    
    redirect('concesionari.php' . ($loc_filtru ? '?loc=' . $loc_filtru : ''));
}

// Construiește query-ul pentru concesionari
$where_clause = '';
$params = [];

if ($loc_filtru) {
    $where_clause = 'WHERE co.id_loc = ?';
    $params[] = $loc_filtru;
} elseif (hasRole('paroh')) {
    $where_clause = 'WHERE p.id_parohie = ?';
    $params[] = $_SESSION['user_parohie'];
} elseif (hasRole('protopop')) {
    $where_clause = 'WHERE pa.id_proterie = ?';
    $params[] = $_SESSION['user_proterie'];
}

$stmt = $pdo->prepare("
    SELECT co.*, lc.zona, lc.rand, c.nume_cimitir, p.nume_parohie
    FROM concesionari co
    LEFT JOIN loc_cimitir lc ON co.id_loc = lc.id_loc
    LEFT JOIN cimitir c ON lc.id_cimitir = c.id_cimitir
    LEFT JOIN parohii p ON c.id_parohie = p.id_parohie
    LEFT JOIN parohii pa ON c.id_parohie = pa.id_parohie
    $where_clause
    ORDER BY co.numele, co.prenumele
");
$stmt->execute($params);
$concesionari = $stmt->fetchAll();

// Obține lista locurilor accesibile
$locuri_query = '';
$locuri_params = [];

if (hasRole('paroh')) {
    $locuri_query = 'WHERE p.id_parohie = ?';
    $locuri_params[] = $_SESSION['user_parohie'];
} elseif (hasRole('protopop')) {
    $locuri_query = 'WHERE p.id_proterie = ?';
    $locuri_params[] = $_SESSION['user_proterie'];
}

$stmt = $pdo->prepare("
    SELECT lc.*, c.nume_cimitir, p.nume_parohie
    FROM loc_cimitir lc
    LEFT JOIN cimitir c ON lc.id_cimitir = c.id_cimitir
    LEFT JOIN parohii p ON c.id_parohie = p.id_parohie
    $locuri_query
    ORDER BY c.nume_cimitir, lc.zona, lc.rand
");
$stmt->execute($locuri_params);
$locuri_accesibile = $stmt->fetchAll();

// Obține informații despre locul filtrat
$loc_info = null;
if ($loc_filtru) {
    $stmt = $pdo->prepare("
        SELECT lc.*, c.nume_cimitir, p.nume_parohie
        FROM loc_cimitir lc
        LEFT JOIN cimitir c ON lc.id_cimitir = c.id_cimitir
        LEFT JOIN parohii p ON c.id_parohie = p.id_parohie
        WHERE lc.id_loc = ?
    ");
    $stmt->execute([$loc_filtru]);
    $loc_info = $stmt->fetch();
}
?>

<div class="col-12">
    <div class="main-content p-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1 class="h3 mb-0">
                <i class="fas fa-users me-2"></i>
                Gestionare Concesionari
                <?php if ($loc_info): ?>
                    <small class="text-muted">- Loc <?php echo htmlspecialchars($loc_info['zona'] . ' / ' . $loc_info['rand']); ?></small>
                <?php endif; ?>
            </h1>
            <div>
                <a href="locuri_cimitir.php" class="btn btn-secondary me-2">
                    <i class="fas fa-arrow-left me-2"></i>Înapoi la Locuri
                </a>
                <a href="taxe_cimitir.php" class="btn btn-info me-2">
                    <i class="fas fa-money-bill me-2"></i>Taxe Cimitir
                </a>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#concesionarModal">
                    <i class="fas fa-plus me-2"></i>Adaugă Concesionar
                </button>
            </div>
        </div>
        
        <?php if ($loc_info): ?>
        <div class="alert alert-info mb-4">
            <i class="fas fa-info-circle me-2"></i>
            <strong>Loc:</strong> Zona <?php echo htmlspecialchars($loc_info['zona']); ?>, Rând <?php echo htmlspecialchars($loc_info['rand']); ?> - 
            <strong>Cimitir:</strong> <?php echo htmlspecialchars($loc_info['nume_cimitir']); ?> - 
            <strong>Parohia:</strong> <?php echo htmlspecialchars($loc_info['nume_parohie']); ?>
        </div>
        <?php endif; ?>
        
        <div class="card shadow">
            <div class="card-header">
                <h6 class="m-0 font-weight-bold">
                    <i class="fas fa-list me-2"></i>
                    Lista Concesionarilor
                </h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered data-table" width="100%" cellspacing="0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Nume Complet</th>
                                <th>CNP</th>
                                <th>Locul</th>
                                <th>Contact</th>
                                <th>Adresa</th>
                                <th class="table-actions">Acțiuni</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($concesionari as $concesionar): ?>
                            <tr>
                                <td><?php echo $concesionar['id_cesionar']; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($concesionar['numele'] . ' ' . $concesionar['prenumele']); ?></strong>
                                </td>
                                <td><?php echo htmlspecialchars($concesionar['cnp']); ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($concesionar['nume_cimitir']); ?></strong>
                                    <br><small class="text-muted">
                                        Zona <?php echo htmlspecialchars($concesionar['zona']); ?>, 
                                        Rând <?php echo htmlspecialchars($concesionar['rand']); ?>
                                    </small>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($concesionar['nume_parohie']); ?></small>
                                </td>
                                <td>
                                    <?php if (!empty($concesionar['telefon'])): ?>
                                        <i class="fas fa-phone me-1"></i><?php echo htmlspecialchars($concesionar['telefon']); ?><br>
                                    <?php endif; ?>
                                    <?php if (!empty($concesionar['email'])): ?>
                                        <i class="fas fa-envelope me-1"></i><?php echo htmlspecialchars($concesionar['email']); ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($concesionar['adresa'])): ?>
                                        <?php echo htmlspecialchars($concesionar['adresa']); ?>
                                        <?php if (!empty($concesionar['localitate'])): ?>
                                            <br><small class="text-muted">
                                                <?php echo htmlspecialchars($concesionar['localitate']); ?>
                                                <?php if (!empty($concesionar['judet'])): ?>
                                                    , <?php echo htmlspecialchars($concesionar['judet']); ?>
                                                <?php endif; ?>
                                            </small>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="table-actions">
                                    <a href="taxe_cimitir.php?concesionar=<?php echo $concesionar['id_cesionar']; ?>" 
                                       class="btn btn-sm btn-success" title="Vezi taxele">
                                        <i class="fas fa-money-bill"></i>
                                    </a>
                                    <button type="button" class="btn btn-sm btn-info" 
                                            onclick="editConcesionar(<?php echo htmlspecialchars(json_encode($concesionar)); ?>)">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="?delete=<?php echo $concesionar['id_cesionar']; ?><?php echo $loc_filtru ? '&loc=' . $loc_filtru : ''; ?>" 
                                       class="btn btn-sm btn-danger"
                                       onclick="return confirmDelete(this.href, 'Sunteți sigur că doriți să ștergeți acest concesionar?')">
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

<!-- Modal pentru adăugare/editare concesionar -->
<div class="modal fade" id="concesionarModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="concesionarModalTitle">
                    <i class="fas fa-user me-2"></i>
                    Adaugă Concesionar
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="concesionarForm" method="POST" class="needs-validation" novalidate>
                <div class="modal-body">
                    <input type="hidden" name="action" id="formAction" value="add">
                    <input type="hidden" name="id_cesionar" id="concesionarId">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="numele" class="form-label">Numele *</label>
                            <input type="text" class="form-control" name="numele" id="numele" required>
                            <div class="invalid-feedback">Vă rugăm să introduceți numele.</div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="prenumele" class="form-label">Prenumele *</label>
                            <input type="text" class="form-control" name="prenumele" id="prenumele" required>
                            <div class="invalid-feedback">Vă rugăm să introduceți prenumele.</div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="cnp" class="form-label">CNP *</label>
                            <input type="text" class="form-control" name="cnp" id="cnp" required maxlength="13">
                            <div class="invalid-feedback">Vă rugăm să introduceți CNP-ul.</div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="id_loc" class="form-label">Locul din Cimitir *</label>
                            <select class="form-select" name="id_loc" id="id_loc" required>
                                <option value="">Selectați locul</option>
                                <?php foreach ($locuri_accesibile as $loc): ?>
                                    <option value="<?php echo $loc['id_loc']; ?>" 
                                            <?php echo ($loc_filtru == $loc['id_loc']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($loc['nume_cimitir'] . ' - Zona ' . $loc['zona'] . ', Rând ' . $loc['rand']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Vă rugăm să selectați locul.</div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="adresa" class="form-label">Adresa</label>
                        <input type="text" class="form-control" name="adresa" id="adresa">
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="localitate" class="form-label">Localitate</label>
                            <input type="text" class="form-control" name="localitate" id="localitate">
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="judet" class="form-label">Județ</label>
                            <input type="text" class="form-control" name="judet" id="judet">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="telefon" class="form-label">Telefon</label>
                            <input type="text" class="form-control" name="telefon" id="telefon">
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" class="form-control" name="email" id="email">
                        </div>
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
function editConcesionar(concesionar) {
    document.getElementById('concesionarModalTitle').innerHTML = '<i class="fas fa-edit me-2"></i>Editează Concesionar';
    document.getElementById('formAction').value = 'edit';
    document.getElementById('concesionarId').value = concesionar.id_cesionar;
    document.getElementById('numele').value = concesionar.numele;
    document.getElementById('prenumele').value = concesionar.prenumele;
    document.getElementById('cnp').value = concesionar.cnp;
    document.getElementById('id_loc').value = concesionar.id_loc || '';
    document.getElementById('adresa').value = concesionar.adresa || '';
    document.getElementById('localitate').value = concesionar.localitate || '';
    document.getElementById('judet').value = concesionar.judet || '';
    document.getElementById('telefon').value = concesionar.telefon || '';
    document.getElementById('email').value = concesionar.email || '';
    
    new bootstrap.Modal(document.getElementById('concesionarModal')).show();
}

// Reset form când se închide modalul
document.getElementById('concesionarModal').addEventListener('hidden.bs.modal', function () {
    document.getElementById('concesionarForm').reset();
    document.getElementById('concesionarForm').classList.remove('was-validated');
    document.getElementById('concesionarModalTitle').innerHTML = '<i class="fas fa-user me-2"></i>Adaugă Concesionar';
    document.getElementById('formAction').value = 'add';
    document.getElementById('concesionarId').value = '';
    
    // Păstrează filtrul de loc dacă există
    <?php if ($loc_filtru): ?>
    document.getElementById('id_loc').value = '<?php echo $loc_filtru; ?>';
    <?php endif; ?>
});
</script>

<?php require_once '../includes/footer.php'; ?>