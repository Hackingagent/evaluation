<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('student');

$user = currentUser();
$db = getDB();

$stmt = $db->prepare('SELECT COUNT(*) FROM exam_submissions WHERE student_id = ?');
$stmt->execute([$user['id']]);
if ((int) $stmt->fetchColumn() === 0) {
    flash('error', 'You cannot view results until you have written and submitted an exam.');
    header('Location: dashboard.php');
    exit;
}

$results = $db->prepare("
    SELECT e.id AS eval_id, e.title, s.id AS sub_id, s.submitted_at, s.score, s.grade, s.review_status, u.full_name AS lecturer_name
    FROM exam_submissions s
    JOIN evaluations e ON s.evaluation_id = e.id
    JOIN users u ON e.lecturer_id = u.id
    WHERE s.student_id = ?
    ORDER BY s.submitted_at DESC
");
$results->execute([$user['id']]);
$results = $results->fetchAll();

$pageTitle = 'View Results - Student';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container dashboard-page">
    <h1>View Results</h1>
    <p class="subtitle">Results published by your lecturer</p>

    <?php if (empty($results)): ?>
        <p class="empty-state">No submissions found.</p>
    <?php else: ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Evaluation</th>
                    <th>Lecturer</th>
                    <th>Submitted</th>
                    <th>Score</th>
                    <th>Grade</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($results as $r): 
                    $isReleased = ($r['review_status'] === 'released');
                ?>
                    <tr>
                        <td><?= htmlspecialchars($r['title']) ?></td>
                        <td><?= htmlspecialchars($r['lecturer_name']) ?></td>
                        <td><?= htmlspecialchars(date('M j, Y H:i', strtotime($r['submitted_at']))) ?></td>
                        <td><?= $isReleased ? ($r['score'] !== null ? htmlspecialchars($r['score']) : '—') : '—' ?></td>
                        <td><?= $isReleased ? htmlspecialchars($r['grade'] ?? '—') : '—' ?></td>
                        <td>
                            <?php if ($isReleased): ?>
                                <span class="badge badge-success">Results Available</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Pending Review</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php if ($isReleased): ?>
                        <tr>
                            <td colspan="6" style="background: #fdfdfd; padding: 0 20px 20px 20px;">
                                <div class="feedback-details" style="border: 1px solid #eee; padding: 15px; border-radius: 4px;">
                                    <strong>AI Feedback & Breakdown:</strong>
                                    <?php
                                    $ans = $db->prepare('SELECT a.*, q.question_text FROM answers a JOIN questions q ON a.question_id = q.id WHERE a.submission_id = ?');
                                    $ans->execute([$r['sub_id']]);
                                    foreach ($ans->fetchAll() as $a):
                                    ?>
                                        <div style="margin-top: 10px; border-bottom: 1px solid #f0f0f0; padding-bottom: 10px;">
                                            <p style="margin: 0; font-weight: 500;">Q: <?= htmlspecialchars($a['question_text']) ?></p>
                                            <p style="margin: 5px 0 0 0; color: #666; font-size: 0.9em;">
                                                <em>Score: <?= (float)$a['ai_score'] ?></em> | <?= nl2br(htmlspecialchars($a['ai_feedback'])) ?>
                                            </p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <p><a href="dashboard.php">&larr; Back to Dashboard</a></p>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
