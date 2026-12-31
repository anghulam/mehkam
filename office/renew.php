<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../config/db.php';
require_once '../includes/functions.php';

// requires login but NOT requireOffice (which would redirect here)
if (!isLoggedIn() || !isOffice()) {
    header("Location: ../index.php"); exit;
}

$oid  = (int)($_SESSION['office_id'] ?? 0);
$uid  = (int)($_SESSION['user_id']   ?? 0);
if (!$oid) { header("Location: ../index.php"); exit; }

$office_row = $conn->query("SELECT * FROM offices WHERE id=$oid LIMIT 1")->fetch_assoc();
if (!$office_row) { header("Location: ../index.php"); exit; }

// If office is active, no need to be here
if ($office_row['status'] === 'active') {
    header("Location: dashboard.php"); exit;
}

// Helper: sc()
function sc_local($conn, $key, $default='') {
    $k = $conn->real_escape_string($key);
    $r = $conn->query("SELECT value FROM site_content WHERE key_name='$k' LIMIT 1");
    if ($r && $row = $r->fetch_assoc()) return $row['value'];
    return $default;
}
$site_name = sc_local($conn,'site_name','محكام');
$bk_name   = sc_local($conn,'platform_bank_name','');
$bk_iban   = sc_local($conn,'platform_bank_iban','');
$bk_acct   = sc_local($conn,'platform_bank_account','');
$bk_note   = sc_local($conn,'platform_payment_instructions','');
$trial_days= (int)sc_local($conn,'trial_days','14');

$error   = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payment_method = 'bank';
    $payment_ref    = trim($_POST['payment_ref'] ?? '');
    $notes          = trim($_POST['renewal_notes'] ?? '');

    // Handle receipt upload
    if (!empty($_FILES['bank_receipt']['tmp_name'])) {
        $receipt_dir = dirname(__DIR__).'/uploads/receipts/';
        if (!is_dir($receipt_dir)) mkdir($receipt_dir, 0755, true);
        $ext = strtolower(pathinfo($_FILES['bank_receipt']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','gif','pdf'])) {
            $error = 'نوع الملف غير مسموح. يُسمح بـ: JPG, PNG, PDF';
        } elseif ($_FILES['bank_receipt']['size'] > 5 * 1024 * 1024) {
            $error = 'حجم الملف يتجاوز 5 ميجابايت';
        } else {
            $receipt_name = 'renewal_'.$oid.'_'.time().'_'.bin2hex(random_bytes(4)).'.'.$ext;
            if (move_uploaded_file($_FILES['bank_receipt']['tmp_name'], $receipt_dir.$receipt_name)) {
                $payment_ref = 'uploads/receipts/'.$receipt_name;
            } else {
                $error = 'فشل رفع الإيصال، يرجى المحاولة لاحقاً';
            }
        }
    }

    if (!$error && empty($payment_ref)) {
        $error = 'يرجى رفع إيصال التحويل البنكي أو إدخال مرجع الدفع';
    }

    if (!$error) {
        $pm  = $conn->real_escape_string($payment_method);
        $pr  = $conn->real_escape_string($payment_ref);
        $nt  = $conn->real_escape_string($notes);
        $ono = $conn->real_escape_string($office_row['name']);
        $conn->query("UPDATE offices SET payment_method='$pm', payment_ref='$pr', status='expired' WHERE id=$oid");
        $conn->query("INSERT INTO notifications(title,message,type)
            VALUES('طلب تجديد اشتراك','مكتب \"$ono\" أرسل إيصال التجديد — مرجع: $pr','warning')");
        unset($_SESSION['renewal_required']);
        $success = true;
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>تجديد الاشتراك | <?= e($site_name) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.rtl.min.css">
<style>
*{font-family:'Tajawal',sans-serif;box-sizing:border-box}
body{background:#f1f5f9;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
.rn-card{background:#fff;border-radius:20px;box-shadow:0 8px 32px rgba(0,0,0,.1);max-width:560px;width:100%}
.rn-head{background:linear-gradient(135deg,#0c1b36,#1a3a6e);border-radius:20px 20px 0 0;padding:28px 32px;text-align:center;color:#fff}
.rn-head h2{font-size:22px;font-weight:800;margin-bottom:6px}
.rn-head p{font-size:13px;color:rgba(255,255,255,.75);margin:0}
.rn-body{padding:28px 32px}
.rn-bank{background:#fefce8;border:1.5px solid #fde68a;border-radius:12px;padding:18px 20px;margin-bottom:24px}
.rn-bank h6{font-size:14px;font-weight:700;color:#92400e;margin-bottom:12px;display:flex;align-items:center;gap:8px}
.rn-row{display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid rgba(253,230,138,.5)}
.rn-row:last-child{border-bottom:none}
.rn-lbl{font-size:13px;color:#78716c;font-weight:500}
.rn-val{font-size:13px;font-weight:700;color:#1c1917;text-align:left;direction:ltr}
.rn-label{font-size:14px;font-weight:600;color:#374151;margin-bottom:6px;display:block}
.rn-input{width:100%;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:14px;font-family:inherit;transition:border-color .2s}
.rn-input:focus{outline:none;border-color:#1a3a6e}
.rn-upload{border:2px dashed #cbd5e1;border-radius:10px;padding:18px;text-align:center;background:#f8fafc;cursor:pointer;transition:border-color .2s}
.rn-upload:hover{border-color:#1a3a6e}
.rn-btn{width:100%;padding:14px;background:linear-gradient(135deg,#0c1b36,#1a3a6e);color:#fff;border:none;border-radius:12px;font-size:16px;font-weight:700;cursor:pointer;transition:opacity .2s;display:flex;align-items:center;justify-content:center;gap:10px}
.rn-btn:hover{opacity:.9}
.rn-logout{text-align:center;margin-top:16px;font-size:13px;color:#9ca3af}
.rn-logout a{color:#64748b;text-decoration:none;font-weight:600}
</style>
</head>
<body>
<div class="rn-card">

  <?php if ($success): ?>
  <div class="rn-head" style="background:linear-gradient(135deg,#064e3b,#065f46)">
    <div style="width:60px;height:60px;border-radius:50%;background:rgba(255,255,255,.15);display:flex;align-items:center;justify-content:center;margin:0 auto 14px;font-size:26px">
      <i class="fas fa-check-circle"></i>
    </div>
    <h2>تم استلام طلبك!</h2>
    <p>سيراجع فريقنا إيصالك ويفعّل اشتراكك خلال 24–48 ساعة</p>
  </div>
  <div class="rn-body" style="text-align:center">
    <p style="font-size:14px;color:#6b7280;margin-bottom:24px">
      سنتواصل معك على <strong><?= e($_SESSION['username'] ?? '') ?></strong> بعد تأكيد الدفع.
    </p>
    <div class="rn-logout">
      <a href="../index.php">العودة لصفحة الدخول</a>
    </div>
  </div>

  <?php else: ?>
  <div class="rn-head">
    <div style="width:52px;height:52px;border-radius:14px;background:rgba(201,162,39,.25);display:flex;align-items:center;justify-content:center;margin:0 auto 14px;font-size:22px;color:#c9a227">
      <i class="fas fa-rotate"></i>
    </div>
    <h2>تجديد الاشتراك</h2>
    <p>انتهت فترة التجربة المجانية لمكتب <strong><?= e($office_row['name']) ?></strong></p>
  </div>
  <div class="rn-body">

    <?php if ($error): ?>
    <div style="background:#fef2f2;border:1px solid #fca5a5;border-radius:10px;padding:12px 16px;margin-bottom:18px;font-size:13px;color:#991b1b;display:flex;align-items:center;gap:8px">
      <i class="fas fa-exclamation-circle"></i> <?= e($error) ?>
    </div>
    <?php endif; ?>

    <?php if ($bk_name || $bk_iban): ?>
    <div class="rn-bank">
      <h6><i class="fas fa-university"></i> بيانات التحويل البنكي</h6>
      <?php if ($bk_name): ?>
      <div class="rn-row">
        <span class="rn-lbl">البنك</span>
        <span class="rn-val"><?= e($bk_name) ?></span>
      </div>
      <?php endif; ?>
      <?php if ($bk_iban): ?>
      <div class="rn-row">
        <span class="rn-lbl">IBAN</span>
        <span class="rn-val" style="font-size:12px;letter-spacing:.5px"><?= e($bk_iban) ?></span>
      </div>
      <?php endif; ?>
      <?php if ($bk_acct): ?>
      <div class="rn-row">
        <span class="rn-lbl">رقم الحساب</span>
        <span class="rn-val"><?= e($bk_acct) ?></span>
      </div>
      <?php endif; ?>
      <?php if ($bk_note): ?>
      <div style="margin-top:10px;font-size:12px;color:#92400e">
        <i class="fas fa-info-circle me-1"></i><?= nl2br(e($bk_note)) ?>
      </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">
      <div class="mb-4">
        <label class="rn-label">رفع إيصال التحويل <span style="color:#ef4444">*</span></label>
        <div class="rn-upload" id="uploadZone" onclick="document.getElementById('receiptFile').click()">
          <i class="fas fa-upload" style="font-size:24px;color:#94a3b8;display:block;margin-bottom:8px"></i>
          <div style="font-size:13px;color:#64748b" id="uploadLabel">اضغط لرفع صورة إيصال التحويل</div>
          <div style="font-size:11px;color:#94a3b8;margin-top:4px">PNG، JPG، PDF — بحد أقصى 5 ميجابايت</div>
        </div>
        <input type="file" id="receiptFile" name="bank_receipt" accept="image/*,application/pdf" style="display:none" onchange="onFileSelected(this)">
      </div>

      <div class="mb-4">
        <label class="rn-label" for="payment_ref">مرجع الدفع (اختياري)</label>
        <input type="text" class="rn-input" id="payment_ref" name="payment_ref"
               placeholder="رقم العملية أو مرجع التحويل البنكي"
               value="<?= e($_POST['payment_ref'] ?? '') ?>">
      </div>

      <div class="mb-4">
        <label class="rn-label" for="renewal_notes">ملاحظات (اختياري)</label>
        <textarea class="rn-input" id="renewal_notes" name="renewal_notes" rows="2"
                  placeholder="أي ملاحظات إضافية للفريق"><?= e($_POST['renewal_notes'] ?? '') ?></textarea>
      </div>

      <button type="submit" class="rn-btn">
        <i class="fas fa-paper-plane"></i>
        إرسال طلب التجديد
      </button>
    </form>

    <div class="rn-logout">
      <a href="../index.php?logout=1" onclick="fetch('../logout.php')">تسجيل الخروج</a>
    </div>
  </div>
  <?php endif; ?>

</div>

<script>
function onFileSelected(inp) {
  var f = inp.files[0];
  if (!f) return;
  if (f.size > 5 * 1024 * 1024) {
    alert('حجم الملف يتجاوز 5 ميجابايت');
    inp.value = '';
    return;
  }
  document.getElementById('uploadLabel').textContent = f.name;
  document.getElementById('uploadZone').style.borderColor = '#16a34a';
  document.getElementById('uploadZone').style.background  = '#f0fdf4';
}
</script>
</body>
</html>
