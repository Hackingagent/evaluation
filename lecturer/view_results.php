<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('lecturer');

$user = currentUser();
$db = getDB();
$evalId = (int) ($_GET['id'] ?? 0);

$eval = $db->prepare('SELECT * FROM evaluations WHERE id = ? AND lecturer_id = ?');
$eval->execute([$evalId, $user['id']]);
$eval = $eval->fetch();

if (!$eval) {
    header('Location: create_evaluation.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['submission_id'])) {
    $subId = (int) $_POST['submission_id'];
    
    if ($_POST['action'] === 'save_score') {
        $score = (float) $_POST['score'];
        $grade = trim($_POST['grade'] ?? '');
        $db->prepare('UPDATE exam_submissions s JOIN evaluations e ON s.evaluation_id = e.id SET s.score = ?, s.grade = ? WHERE s.id = ? AND e.lecturer_id = ?')
            ->execute([$score, $grade, $subId, $user['id']]);
        flash('success', 'Score updated.');
    } elseif ($_POST['action'] === 'save_answer') {
        $ansId = (int) $_POST['answer_id'];
        $s = (float) $_POST['answer_score'];
        $f = trim($_POST['answer_feedback']);
        $db->prepare('UPDATE answers a JOIN exam_submissions s ON a.submission_id = s.id JOIN evaluations e ON s.evaluation_id = e.id SET a.ai_score = ?, a.ai_feedback = ? WHERE a.id = ? AND e.lecturer_id = ?')
            ->execute([$s, $f, $ansId, $user['id']]);
        flash('success', 'Answer marking updated.');
    } elseif ($_POST['action'] === 'release') {
        $db->prepare('UPDATE exam_submissions s JOIN evaluations e ON s.evaluation_id = e.id SET s.review_status = "released" WHERE s.id = ? AND e.lecturer_id = ?')
            ->execute([$subId, $user['id']]);
        flash('success', 'Results released to student.');
    }
    
    header('Location: view_results.php?id=' . $evalId);
    exit;
}

$submissions = $db->prepare("
    SELECT s.*, u.full_name, u.email
    FROM exam_submissions s
    JOIN users u ON s.student_id = u.id
    WHERE s.evaluation_id = ?
    ORDER BY s.submitted_at DESC
");
$submissions->execute([$evalId]);
$submissions = $submissions->fetchAll();

$pageTitle = 'View Results - Lecturer';
require_once __DIR__ . '/../includes/header.php';
$flash = getFlash();
?>

<div class="container dashboard-page">
    <h1>View Results — <?= htmlspecialchars($eval['title']) ?></h1>
    <?php if ($flash): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>"><?= htmlspecialchars($flash['message']) ?></div>
    <?php endif; ?>

    <?php if (empty($submissions)): ?>
        <p class="empty-state">No student submissions yet.</p>
    <?php else: ?>
        <?php foreach ($submissions as $sub): ?>
            <div class="panel submission-panel">
                <h3><?= htmlspecialchars($sub['full_name']) ?></h3>
                <p class="meta"><?= htmlspecialchars($sub['email']) ?></p>
                <p>Submitted: <?= date('M j, Y H:i', strtotime($sub['submitted_at'])) ?></p>

                <?php
                $ans = $db->prepare('SELECT a.*, q.question_text, q.points FROM answers a JOIN questions q ON a.question_id = q.id WHERE a.submission_id = ?');
                $ans->execute([$sub['id']]);
                foreach ($ans->fetchAll() as $a):
                ?>
                    <div class="answer-block" style="border-left: 4px solid #eee; padding-left: 15px; margin-bottom: 20px;">
                        <strong><?= htmlspecialchars($a['question_text']) ?> <span class="meta">(<?= (int)$a['points'] ?> pts)</span></strong>
                        <p style="margin: 5px 0;">Student Answer: <?= nl2br(htmlspecialchars($a['answer_text'])) ?></p>
                        
                        <form method="post" class="ai-marking-result" style="background: #f9f9f9; padding: 10px; border-radius: 4px; font-size: 0.9em; margin-top: 10px;">
                            <input type="hidden" name="action" value="save_answer">
                            <input type="hidden" name="submission_id" value="<?= (int) $sub['id'] ?>">
                            <input type="hidden" name="answer_id" value="<?= (int) $a['id'] ?>">
                            
                            <div style="display: flex; gap: 10px; align-items: start;">
                                <div style="flex: 1;">
                                    <label style="display: block; font-size: 0.8em; font-weight: bold; color: #666;">AI/Final Feedback:</label>
                                    <textarea name="answer_feedback" style="width: 100%; min-height: 60px; font-size: 0.95em; padding: 5px; border: 1px solid #ddd; border-radius: 3px; margin-top: 5px;"><?= htmlspecialchars($a['ai_feedback'] ?? '') ?></textarea>
                                </div>
                                <div style="width: 100px;">
                                    <label style="display: block; font-size: 0.8em; font-weight: bold; color: #666;">Score:</label>
                                    <input type="number" name="answer_score" step="0.01" max="<?= (float)$a['points'] ?>" value="<?= htmlspecialchars($a['ai_score'] ?? '0') ?>" style="width: 100%; padding: 5px; border: 1px solid #ddd; border-radius: 3px; margin-top: 5px;">
                                    <button type="submit" class="btn btn-sm btn-outline" style="margin-top: 10px; width: 100%;">Update</button>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endforeach; ?>

                <div class="submission-actions" style="margin-top: 20px; display: flex; gap: 10px; align-items: center; border-top: 1px solid #eee; padding-top: 15px;">
                    <form method="post" class="ems-form inline-score-form" style="display: flex; gap: 10px; margin:0;">
                        <input type="hidden" name="action" value="save_score">
                        <input type="hidden" name="submission_id" value="<?= (int) $sub['id'] ?>">
                        <input type="number" name="score" step="0.01" value="<?= htmlspecialchars($sub['score'] ?? '') ?>" placeholder="Final Score" style="width: 100px;">
                        <input type="text" name="grade" value="<?= htmlspecialchars($sub['grade'] ?? '') ?>" placeholder="Grade" style="width: 80px;">
                        <button type="submit" class="btn btn-sm btn-primary">Save Score</button>
                    </form>

                    <?php if ($sub['review_status'] === 'pending'): ?>
                        <form method="post" class="inline-form" onsubmit="return confirm('Release results to this student?');">
                            <input type="hidden" name="action" value="release">
                            <input type="hidden" name="submission_id" value="<?= (int) $sub['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-success">Approve & Release Results</button>
                        </form>
                    <?php else: ?>
                        <span class="badge badge-success">Released</span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <p><a href="create_evaluation.php?id=<?= $evalId ?>">&larr; Back</a></p>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
