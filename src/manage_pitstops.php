<?php
require_once 'config/database.php';
requireLogin();

$pageTitle = 'Quản lý Pit-stop — F1 Championship';
$message = '';
$messageType = '';

// Process POST request to save pit stops
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_pitstops') {
    $stageId = intval($_POST['stage_id']);
    $contractId = intval($_POST['contract_id']);
    $laps = $_POST['lap_number'] ?? [];
    $durations = $_POST['duration'] ?? [];
    $tyres = $_POST['tyre_type'] ?? [];
    $userId = getCurrentUser()['id'];
    $role = getCurrentUser()['role'];

    try {
        $pitStops = [];
        for ($i = 0; $i < count($laps); $i++) {
            if (!empty($laps[$i]) && !empty($durations[$i])) {
                $pitStops[] = [
                    'lap_number' => intval($laps[$i]),
                    'duration' => floatval(str_replace(',', '.', $durations[$i])),
                    'tyre_type' => trim($tyres[$i])
                ];
            }
        }

        $jsonPayload = empty($pitStops) ? NULL : json_encode($pitStops);

        $stmt = $conn->prepare("CALL sp_manage_pitstops(?, ?, ?, ?)");
        $stmt->bind_param("siis", $role, $stageId, $contractId, $jsonPayload);
        $stmt->execute();
        $stmt->close();

        $message = 'Lưu thông tin pit-stop thành công!';
        $messageType = 'success';
    } catch (Exception $e) {
        $message = 'Lỗi cập nhật: ' . $e->getMessage();
        $messageType = 'error';
    }
}

// Fetch stages
$stages = $conn->query("
    SELECT s.id, s.name, s.location, s.race_date, s.number_laps 
    FROM stage s 
    ORDER BY s.stage_order ASC
");

$selectedStage = $_GET['stage_id'] ?? $_POST['stage_id'] ?? '';
$selectedTeam = $_GET['team_id'] ?? $_POST['team_id'] ?? '';
$selectedContract = $_GET['contract_id'] ?? $_POST['contract_id'] ?? '';

$teams = [];
if ($selectedStage) {
    // Teams that have racers registered in this stage
    $stmt = $conn->prepare("
        SELECT DISTINCT t.id, t.name 
        FROM team t
        JOIN contract c ON t.id = c.team_id
        JOIN registration reg ON c.id = reg.contract_id
        WHERE reg.stage_id = ?
        ORDER BY t.name ASC
    ");
    $stmt->bind_param("i", $selectedStage);
    $stmt->execute();
    $teams = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$racers = [];
if ($selectedStage && $selectedTeam) {
    $stmt = $conn->prepare("
        SELECT c.id as contract_id, r.name, r.driver_code
        FROM racer r
        JOIN contract c ON r.id = c.racer_id
        JOIN registration reg ON c.id = reg.contract_id
        WHERE reg.stage_id = ? AND c.team_id = ?
        ORDER BY r.name ASC
    ");
    $stmt->bind_param("ii", $selectedStage, $selectedTeam);
    $stmt->execute();
    $racers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$currentPitStops = [];
if ($selectedStage && $selectedContract) {
    $stmt = $conn->prepare("
        SELECT lap_number, duration, tyre_type 
        FROM pit_stop 
        WHERE stage_id = ? AND contract_id = ?
        ORDER BY lap_number ASC
    ");
    $stmt->bind_param("ii", $selectedStage, $selectedContract);
    $stmt->execute();
    $currentPitStops = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

require_once 'includes/header.php';
?>

<div class="page-container">
    <h1 class="page-title"><i class="fas fa-tools"></i> Quản Lý Pit-stop</h1>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $messageType; ?>">
            <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="filter-bar">
        <form method="GET" action="manage_pitstops.php" style="display: flex; gap: 15px; width: 100%; flex-wrap: wrap;">
            <div class="form-group" style="flex: 1; min-width: 200px;">
                <label for="stage_id">Chặng đua</label>
                <select name="stage_id" id="stage_id" onchange="this.form.submit()">
                    <option value="">— Chọn chặng đua —</option>
                    <?php
                    $stages->data_seek(0);
                    while ($s = $stages->fetch_assoc()):
                    ?>
                        <option value="<?php echo $s['id']; ?>" <?php echo $selectedStage == $s['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($s['name']); ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            
            <?php if ($selectedStage): ?>
            <div class="form-group" style="flex: 1; min-width: 200px;">
                <label for="team_id">Đội đua</label>
                <select name="team_id" id="team_id" onchange="this.form.submit()">
                    <option value="">— Chọn đội đua —</option>
                    <?php foreach ($teams as $t): ?>
                        <option value="<?php echo $t['id']; ?>" <?php echo $selectedTeam == $t['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($t['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <?php if ($selectedTeam): ?>
            <div class="form-group" style="flex: 1; min-width: 200px;">
                <label for="contract_id">Tay đua</label>
                <select name="contract_id" id="contract_id" onchange="this.form.submit()">
                    <option value="">— Chọn tay đua —</option>
                    <?php foreach ($racers as $r): ?>
                        <option value="<?php echo $r['contract_id']; ?>" <?php echo $selectedContract == $r['contract_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($r['name'] . ' (' . $r['driver_code'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($selectedStage && $selectedContract): ?>
        <div class="card" style="margin-top: 20px; padding: 20px;">
            <h3>Chi tiết Pit-stop</h3>
            <form method="POST" action="manage_pitstops.php" id="pitstop-form">
                <input type="hidden" name="action" value="save_pitstops">
                <input type="hidden" name="stage_id" value="<?php echo $selectedStage; ?>">
                <input type="hidden" name="team_id" value="<?php echo $selectedTeam; ?>">
                <input type="hidden" name="contract_id" value="<?php echo $selectedContract; ?>">

                <table class="data-table" id="pitstop-table">
                    <thead>
                        <tr>
                            <th>Vòng đua (Lap)</th>
                            <th>Thời gian (Giây)</th>
                            <th>Loại lốp (Tyre)</th>
                            <th>Hành động</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($currentPitStops)): ?>
                            <tr class="empty-row"><td colspan="4" style="text-align: center;">Chưa có dữ liệu. Hãy thêm pit-stop mới.</td></tr>
                        <?php else: ?>
                            <?php foreach ($currentPitStops as $ps): ?>
                                <tr>
                                    <td><input type="number" name="lap_number[]" class="form-control" value="<?php echo htmlspecialchars($ps['lap_number']); ?>" min="1" required></td>
                                    <td><input type="text" name="duration[]" class="form-control" value="<?php echo htmlspecialchars($ps['duration']); ?>" placeholder="Vd: 2.5 hay 2,5" required></td>
                                    <td>
                                        <select name="tyre_type[]" class="form-control">
                                            <option value="Soft" <?php echo $ps['tyre_type'] === 'Soft' ? 'selected' : ''; ?>>Soft</option>
                                            <option value="Medium" <?php echo $ps['tyre_type'] === 'Medium' ? 'selected' : ''; ?>>Medium</option>
                                            <option value="Hard" <?php echo $ps['tyre_type'] === 'Hard' ? 'selected' : ''; ?>>Hard</option>
                                            <option value="Intermediate" <?php echo $ps['tyre_type'] === 'Intermediate' ? 'selected' : ''; ?>>Intermediate</option>
                                            <option value="Wet" <?php echo $ps['tyre_type'] === 'Wet' ? 'selected' : ''; ?>>Wet</option>
                                        </select>
                                    </td>
                                    <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove(); checkEmpty();"><i class="fas fa-trash"></i></button></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

                <div style="margin-top: 15px; display: flex; gap: 10px;">
                    <button type="button" class="btn btn-info" onclick="addPitStopRow()"><i class="fas fa-plus"></i> Thêm Pit-stop</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> Lưu thông tin</button>
                </div>
            </form>
        </div>

        <script>
        function checkEmpty() {
            const tbody = document.querySelector('#pitstop-table tbody');
            if (tbody.querySelectorAll('tr:not(.empty-row)').length === 0) {
                if (!tbody.querySelector('.empty-row')) {
                    tbody.innerHTML = '<tr class="empty-row"><td colspan="4" style="text-align: center;">Chưa có dữ liệu. Hãy thêm pit-stop mới.</td></tr>';
                }
            }
        }

        function addPitStopRow() {
            const tbody = document.querySelector('#pitstop-table tbody');
            const emptyRow = tbody.querySelector('.empty-row');
            if (emptyRow) emptyRow.remove();

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td><input type="number" name="lap_number[]" class="form-control" placeholder="Vd: 15" min="1" required></td>
                <td><input type="text" name="duration[]" class="form-control" placeholder="Vd: 2.5 hay 2,5" required></td>
                <td>
                    <select name="tyre_type[]" class="form-control">
                        <option value="Soft">Soft</option>
                        <option value="Medium">Medium</option>
                        <option value="Hard">Hard</option>
                        <option value="Intermediate">Intermediate</option>
                        <option value="Wet">Wet</option>
                    </select>
                </td>
                <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove(); checkEmpty();"><i class="fas fa-trash"></i></button></td>
            `;
            tbody.appendChild(tr);
        }
        </script>
    <?php elseif ($selectedStage): ?>
        <div class="empty-state">
            <i class="fas fa-hand-pointer"></i>
            <p>Vui lòng chọn đội đua và tay đua để quản lý pit-stop.</p>
        </div>
    <?php endif; ?>
</div>

<?php require_once 'includes/footer.php'; ?>
