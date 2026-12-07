<?php
/**
 * SMTP邮箱设置页面
 */

// 加载配置和函数
require_once __DIR__ . '/../includes/common.php';
require_once __DIR__ . '/../includes/smtp.php';
require_once __DIR__ . '/includes/admin_functions.php';

// 检查是否已登录且是管理员
checkAdminAccess();

// 获取数据库实例和表前缀
$db = Database::getInstance();
$prefix = defined('DB_PREFIX') ? DB_PREFIX : 'forum_';

/**
 * 使用已保存的SMTP配置发送测试邮件
 *
 * @param string $to 收件人邮箱
 * @param string $errorMsg 失败时的错误信息（引用返回）
 * @return bool 是否发送成功
 */
function sendTestEmail($to, &$errorMsg) {
    $errorMsg = '';
    try {
        $db = Database::getInstance();
        $prefix = defined('DB_PREFIX') ? DB_PREFIX : 'forum_';

        // 读取已保存的SMTP设置
        $rows = $db->fetchAll("SELECT `setting_key`, `setting_value` FROM `{$prefix}settings` WHERE `setting_key` LIKE 'smtp_%'");
        $smtpSettings = [];
        foreach ($rows as $row) {
            $smtpSettings[$row['setting_key']] = $row['setting_value'];
        }

        // 检查配置是否完整
        if (empty($smtpSettings['smtp_host']) || empty($smtpSettings['smtp_port']) ||
            empty($smtpSettings['smtp_username']) || empty($smtpSettings['smtp_from'])) {
            $errorMsg = 'SMTP 配置不完整，请先在左侧保存完整的配置';
            return false;
        }

        // 加载PHPMailer
        require_once __DIR__ . '/../includes/PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/../includes/PHPMailer/src/SMTP.php';
        require_once __DIR__ . '/../includes/PHPMailer/src/Exception.php';

        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $smtpSettings['smtp_host'];
        $mail->SMTPAuth = true;
        $mail->Username = $smtpSettings['smtp_username'];
        $mail->Password = $smtpSettings['smtp_password'] ?? '';
        if (!empty($smtpSettings['smtp_secure'])) {
            $mail->SMTPSecure = $smtpSettings['smtp_secure'];
        }
        $mail->Port = (int)$smtpSettings['smtp_port'];
        $mail->CharSet = 'UTF-8';

        // 发件人与收件人
        $mail->setFrom($smtpSettings['smtp_from'], $smtpSettings['smtp_from_name'] ?? '');
        $mail->addAddress($to);

        // 内容
        $mail->isHTML(true);
        $mail->Subject = 'LightForum SMTP 配置测试邮件';
        $mail->Body = '<p>这是一封来自 LightForum 的测试邮件。</p><p>收到此邮件说明 SMTP 配置正确。</p><p>发送时间：' . date('Y-m-d H:i:s') . '</p>';
        $mail->AltBody = strip_tags($mail->Body);

        $mail->send();
        return true;
    } catch (Exception $e) {
        $errorMsg = (isset($mail) && !empty($mail->ErrorInfo)) ? $mail->ErrorInfo : $e->getMessage();
        error_log('测试邮件发送失败: ' . $errorMsg);
        return false;
    }
}

// 获取当前SMTP设置
$smtpSettings = [];
$error = '';
$success = '';
$testError = '';
$testSuccess = '';

try {
    $settings = $db->fetchAll("SELECT `setting_key`, `setting_value` FROM `{$prefix}settings` WHERE `setting_key` LIKE 'smtp_%'");
    foreach ($settings as $setting) {
        $smtpSettings[$setting['setting_key']] = $setting['setting_value'] ? htmlspecialchars($setting['setting_value']) : '';
    }
} catch (Exception $e) {
    $error = '加载设置失败: ' . $e->getMessage();
}

// 处理表单提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';

    if ($action === 'test_email') {
        // 发送测试邮件（使用已保存的配置）
        $testEmail = trim($_POST['test_email'] ?? '');
        if (!filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            $testError = '请输入有效的邮箱地址';
        } else {
            if (sendTestEmail($testEmail, $testError)) {
                $testSuccess = '测试邮件已发送至 ' . $testEmail . '，请查收（若未收到请检查垃圾邮件）';
            } elseif ($testError === '') {
                $testError = '测试邮件发送失败，请检查SMTP配置';
            }
        }
    } else {
        // 保存SMTP配置
        $smtpHost = $_POST['smtp_host'] ?? '';
        $smtpPort = $_POST['smtp_port'] ?? '';
        $smtpSecure = $_POST['smtp_secure'] ?? '';
        $smtpUsername = $_POST['smtp_username'] ?? '';
        $smtpPassword = $_POST['smtp_password'] ?? '';
        $smtpFrom = $_POST['smtp_from'] ?? '';
        $smtpFromName = $_POST['smtp_from_name'] ?? '';

        // 验证输入
        if (empty($smtpHost) || empty($smtpPort) || empty($smtpUsername) || empty($smtpFrom)) {
            $error = '请填写所有必填字段';
        } else {
            try {
                // 更新SMTP设置
                $settings = [
                    ['setting_key' => 'smtp_host', 'setting_value' => $smtpHost],
                    ['setting_key' => 'smtp_port', 'setting_value' => $smtpPort],
                    ['setting_key' => 'smtp_secure', 'setting_value' => $smtpSecure],
                    ['setting_key' => 'smtp_username', 'setting_value' => $smtpUsername],
                    ['setting_key' => 'smtp_from', 'setting_value' => $smtpFrom],
                    ['setting_key' => 'smtp_from_name', 'setting_value' => $smtpFromName]
                ];

                // **关键修改：密码不进行哈希处理，直接存储**
                if (!empty($smtpPassword)) {
                    $settings[] = ['setting_key' => 'smtp_password', 'setting_value' => $smtpPassword]; // 原始密码
                }

                foreach ($settings as $setting) {
                    $exists = $db->fetch(
                        "SELECT * FROM `{$prefix}settings` WHERE `setting_key` = :setting_key",
                        ['setting_key' => $setting['setting_key']]
                    );

                    if ($exists) {
                        $db->update(
                            "{$prefix}settings",
                            ['setting_value' => $setting['setting_value']],
                            'setting_key = :setting_key',
                            ['setting_key' => $setting['setting_key']]
                        );
                    } else {
                        $db->insert(
                            "{$prefix}settings",
                            [
                                'setting_key' => $setting['setting_key'],
                                'setting_value' => $setting['setting_value'],
                                'created_at' => date('Y-m-d H:i:s'),
                                'updated_at' => date('Y-m-d H:i:s')
                            ]
                        );
                    }
                }

                // 记录操作日志
                logAction('update_smtp_settings', 'system', 0);

                $success = 'SMTP设置更新成功';

            } catch (Exception $e) {
                $error = '更新设置失败: ' . $e->getMessage();
            }
        }
    }
}

// 设置页面标题
$page_title = 'SMTP邮箱配置';

// 加载页面头部
include __DIR__ . '/templates/admin_header.php';
?>
<div class="container-fluid">
    <div class="row">
        <!-- 侧边栏 -->
        <?php include __DIR__ . '/templates/admin_sidebar.php'; ?>

        <!-- 主内容区 -->
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">邮箱配置</h1>
            </div>

            <div class="row g-4 pb-3">
                <!-- 左侧：SMTP配置与保存 -->
                <div class="col-lg-7">
                    <div class="card h-100">
                        <div class="card-header">SMTP配置</div>
                        <div class="card-body">
                            <?php if (!empty($error)): ?>
                                <div class="alert alert-danger"><?php echo $error; ?></div>
                            <?php endif; ?>

                            <?php if (!empty($success)): ?>
                                <div class="alert alert-success"><?php echo $success; ?></div>
                            <?php endif; ?>

                            <form method="post" action="smtp_settings.php">
                                <input type="hidden" name="action" value="save">
                                <div class="mb-3">
                                    <label for="smtp_host" class="form-label">SMTP服务器</label>
                                    <input type="text" class="form-control" id="smtp_host" name="smtp_host"
                                           value="<?php echo $smtpSettings['smtp_host']; ?>" required>
                                    <div class="form-text">例如：smtp.gmail.com</div>
                                </div>

                                <div class="mb-3">
                                    <label for="smtp_port" class="form-label">SMTP端口</label>
                                    <input type="number" class="form-control" id="smtp_port" name="smtp_port"
                                           value="<?php echo $smtpSettings['smtp_port']; ?>" required>
                                    <div class="form-text">常见端口：587 (TLS), 465 (SSL), 25 (未加密)</div>
                                </div>

                                <div class="mb-3">
                                    <label for="smtp_secure" class="form-label">加密方式</label>
                                    <select class="form-select" id="smtp_secure" name="smtp_secure">
                                        <option value="" <?php echo (isset($smtpSettings['smtp_secure']) && $smtpSettings['smtp_secure'] == '') ? 'selected' : ''; ?>>无</option>
                                        <option value="tls" <?php echo (isset($smtpSettings['smtp_secure']) && $smtpSettings['smtp_secure'] == 'tls') ? 'selected' : ''; ?>>TLS</option>
                                        <option value="ssl" <?php echo (isset($smtpSettings['smtp_secure']) && $smtpSettings['smtp_secure'] == 'ssl') ? 'selected' : ''; ?>>SSL</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label for="smtp_username" class="form-label">邮箱账号</label>
                                    <input type="email" class="form-control" id="smtp_username" name="smtp_username"
                                           value="<?php echo $smtpSettings['smtp_username']; ?>" required>
                                    <div class="form-text">用于发送邮件的邮箱地址</div>
                                </div>

                                <div class="mb-3">
                                    <label for="smtp_password" class="form-label">邮箱密码</label>
                                    <input type="password" class="form-control" id="smtp_password" name="smtp_password">
                                    <div class="form-text">留空则保持现有密码不变</div>
                                </div>

                                <div class="mb-3">
                                    <label for="smtp_from" class="form-label">发件人邮箱</label>
                                    <input type="email" class="form-control" id="smtp_from" name="smtp_from"
                                           value="<?php echo $smtpSettings['smtp_from']; ?>" required>
                                    <div class="form-text">显示在收件人邮箱中的发件人地址</div>
                                </div>

                                <div class="mb-3">
                                    <label for="smtp_from_name" class="form-label">发件人名称</label>
                                    <input type="text" class="form-control" id="smtp_from_name" name="smtp_from_name"
                                           value="<?php echo $smtpSettings['smtp_from_name']; ?>">
                                    <div class="form-text">显示在收件人邮箱中的发件人名称</div>
                                </div>

                                <button type="submit" class="btn btn-primary">保存设置</button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- 右侧：发送测试邮件 -->
                <div class="col-lg-5">
                    <div class="card h-100">
                        <div class="card-header">发送测试邮件</div>
                        <div class="card-body">
                            <p class="text-muted small">使用左侧已保存的SMTP配置，向指定邮箱发送一封测试邮件，用于验证配置是否正确。修改配置后请先保存再测试。</p>

                            <?php if (!empty($testError)): ?>
                                <div class="alert alert-danger"><?php echo htmlspecialchars($testError); ?></div>
                            <?php endif; ?>

                            <?php if (!empty($testSuccess)): ?>
                                <div class="alert alert-success"><?php echo htmlspecialchars($testSuccess); ?></div>
                            <?php endif; ?>

                            <form method="post" action="smtp_settings.php">
                                <input type="hidden" name="action" value="test_email">
                                <div class="mb-3">
                                    <label for="test_email" class="form-label">收件邮箱地址</label>
                                    <input type="email" class="form-control" id="test_email" name="test_email"
                                           value="<?php echo $smtpSettings['smtp_username']; ?>" required>
                                    <div class="form-text">填写一个可以收信的邮箱地址，默认为当前邮箱账号</div>
                                </div>
                                <button type="submit" class="btn btn-success">发送测试邮件</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<?php
// 加载页面底部
include __DIR__ . '/templates/admin_footer.php';
?>
