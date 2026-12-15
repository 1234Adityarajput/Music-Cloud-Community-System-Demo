<?php
/**
 * 1-Click Database Setup & Health Check Tool for Cloudflare D1
 * Music Cloud Community System (MCCS)
 */
require_once(__DIR__ . '/db_connect.php');

$page_title = "Music Cloud Community - Cloudflare D1 Database Setup & Health Check";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <link rel="stylesheet" href="assets/plugins/fontawesome-free/css/all.min.css">
    <link rel="stylesheet" href="assets/dist/css/adminlte.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #121212 0%, #1e1e24 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #333;
        }
        .setup-card {
            width: 100%;
            max-width: 840px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.6);
            border-radius: 12px;
            overflow: hidden;
            border: none;
            background: #ffffff;
        }
        .setup-header {
            background: linear-gradient(135deg, #f38020 0%, #d95f02 100%);
            color: white;
            padding: 22px 26px;
        }
        .config-badge {
            background: #f4f6f9;
            border-radius: 8px;
            padding: 12px 16px;
            font-size: 13px;
            border: 1px solid #e2e8f0;
        }
        .table-badge {
            display: inline-block;
            background: #e8f4fd;
            color: #0d6efd;
            border: 1px solid #b6d4fe;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 12px;
            margin: 3px 4px 3px 0;
            font-family: monospace;
            font-weight: 600;
        }
        .cred-box {
            background: #f8fafc;
            border-left: 4px solid #28a745;
            padding: 14px 18px;
            border-radius: 4px;
        }
    </style>
</head>
<body>

<div class="card setup-card">
    <div class="setup-header">
        <div class="d-flex align-items-center">
            <i class="fas fa-cloud fa-2x mr-3"></i>
            <div>
                <h4 class="mb-0 font-weight-bold">Cloudflare D1 Database Setup</h4>
                <small class="text-white-50">Music Cloud Community System &bull; Serverless SQLite Production Ready</small>
            </div>
        </div>
    </div>

    <div class="card-body p-4">
        <?php
        $cf_account  = !empty($_POST['cf_account_id']) ? trim($_POST['cf_account_id']) : (defined('CF_ACCOUNT_ID') ? CF_ACCOUNT_ID : '');
        $cf_database = !empty($_POST['cf_d1_database_id']) ? trim($_POST['cf_d1_database_id']) : (defined('CF_D1_DATABASE_ID') ? CF_D1_DATABASE_ID : '');
        $cf_token    = !empty($_POST['cf_api_token']) ? trim($_POST['cf_api_token']) : (defined('CF_API_TOKEN') ? CF_API_TOKEN : '');

        $conn_test = new D1Connection($cf_account, $cf_database, $cf_token);
        $start_time = microtime(true);
        $connected = $conn_test->ping();
        $ping_duration = round((microtime(true) - $start_time) * 1000, 1);

        if ($connected && (isset($_POST['save_credentials']) || isset($_POST['save_and_import']))) {
            $config_data = [
                'cf_account_id'     => $cf_account,
                'cf_d1_database_id' => $cf_database,
                'cf_api_token'      => $cf_token,
            ];
            @file_put_contents(__DIR__ . '/db_config.json', json_encode($config_data, JSON_PRETTY_PRINT));
            echo "<div class='alert alert-success shadow-sm mb-3'><i class='fas fa-check-circle mr-1'></i> <strong>Cloudflare D1 Credentials Saved!</strong></div>";
            if (isset($_POST['save_and_import'])) {
                $_POST['run_import'] = 1;
            }
        }

        echo "<div class='config-badge mb-3'>";
        echo "<div class='row'>";
        echo "<div class='col-sm-6'><strong><i class='fas fa-id-badge mr-1 text-primary'></i> Account ID:</strong> <code>" . htmlspecialchars($cf_account ?: 'Not set') . "</code></div>";
        echo "<div class='col-sm-6'><strong><i class='fas fa-database mr-1 text-primary'></i> D1 Database ID:</strong> <code>" . htmlspecialchars($cf_database ?: 'Not set') . "</code></div>";
        echo "<div class='col-sm-12 mt-2'><strong><i class='fas fa-shield-alt mr-1 text-primary'></i> Transport:</strong> <span class='badge badge-success'>Cloudflare D1 HTTPS REST API</span></div>";
        echo "</div>";
        echo "</div>";

        if (!$connected) {
            $error_text = $conn_test->connect_error ?: $conn_test->error;
            echo "<div class='alert alert-danger shadow-sm'>";
            echo "<h5><i class='icon fas fa-ban mr-2'></i> Cannot Connect to Cloudflare D1</h5>";
            echo "<p class='mb-2'><strong>Connection Error:</strong> <code>" . htmlspecialchars($error_text) . "</code></p>";
            echo "<p class='mb-0 small'>Set <code>CF_API_TOKEN</code>, <code>CF_ACCOUNT_ID</code>, and <code>CF_D1_DATABASE_ID</code> in Render Environment Variables or enter them below:</p>";
            echo "</div>";
        } else {
            echo "<div class='alert alert-success d-flex align-items-center mb-3 shadow-sm'>";
            echo "<i class='fas fa-check-circle fa-2x mr-3 text-success'></i>";
            echo "<div>";
            echo "<strong>Connected to Cloudflare D1 Database!</strong><br>";
            echo "<small class='text-muted'>Engine: " . htmlspecialchars($conn_test->server_info) . " &bull; Response Time: {$ping_duration}ms &bull; HTTPS TLS Active</small>";
            echo "</div>";
            echo "</div>";

            if (isset($_POST['run_import'])) {
                $sql_file = __DIR__ . '/database/music_db_d1.sql';
                if (!file_exists($sql_file)) {
                    echo "<div class='alert alert-danger'>Database dump file (<code>database/music_db_d1.sql</code>) could not be located!</div>";
                } else {
                    $raw_sql = file_get_contents($sql_file);
                    $clean_sql = preg_replace('/^--.*$/m', '', $raw_sql);
                    $statements = array_filter(array_map('trim', explode(';', $clean_sql)));
                    $success_count = 0;
                    $error_count = 0;
                    $errors = [];

                    foreach ($statements as $stmt) {
                        if (!empty($stmt)) {
                            if ($conn_test->query($stmt)) {
                                $success_count++;
                            } else {
                                $error_count++;
                                if (count($errors) < 5) {
                                    $errors[] = $conn_test->error;
                                }
                            }
                        }
                    }

                    echo "<div class='alert alert-success shadow-sm'>";
                    echo "<h5><i class='icon fas fa-check-double mr-2'></i> Cloudflare D1 Import Completed!</h5>";
                    echo "Successfully executed <strong>{$success_count}</strong> SQL statements into Cloudflare D1.";
                    if ($error_count > 0) {
                        echo "<br><small class='text-danger'>Errors ({$error_count}): " . htmlspecialchars(implode(' | ', $errors)) . "</small>";
                    }
                    echo "</div>";
                }
            }

            if (isset($_POST['reset_admin'])) {
                $conn_test->query("CREATE TABLE IF NOT EXISTS `users` (
                  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                  `firstname` TEXT NOT NULL DEFAULT '',
                  `lastname` TEXT NOT NULL DEFAULT '',
                  `gender` TEXT NOT NULL DEFAULT 'Male',
                  `contact` TEXT NOT NULL DEFAULT '',
                  `address` TEXT NOT NULL DEFAULT '',
                  `email` TEXT NOT NULL DEFAULT '',
                  `password` TEXT NOT NULL DEFAULT '',
                  `type` INTEGER NOT NULL DEFAULT 2,
                  `profile_pic` TEXT NOT NULL DEFAULT '',
                  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                )");

                $conn_test->query("INSERT INTO `users` (`id`, `firstname`, `lastname`, `gender`, `contact`, `address`, `email`, `password`, `type`, `profile_pic`) VALUES
                (1, 'Administrator', '', 'Male', '+123546879', '', 'admin@admin.com', '".md5('admin123')."', 1, '')
                ON CONFLICT(id) DO UPDATE SET `password` = '".md5('admin123')."', `type` = 1");

                echo "<div class='alert alert-success shadow-sm'><i class='fas fa-check-circle mr-1'></i> Admin password successfully reset to <code>admin123</code> for <code>admin@admin.com</code>!</div>";
            }

            $tables_res = $conn_test->query("SHOW TABLES");
            $tables = [];
            if (db_is_result($tables_res)) {
                while ($r = $tables_res->fetch_array()) {
                    $tables[] = $r[0];
                }
            }

            $admin_exists = false;
            if (in_array('users', $tables)) {
                $user_check = $conn_test->query("SELECT id, email, firstname, lastname, `type` FROM users WHERE email = 'admin@admin.com' LIMIT 1");
                if (db_is_result($user_check) && $user_check->num_rows > 0) {
                    $admin_exists = true;
                }
            }

            echo "<div class='mb-3'>";
            echo "<h6><strong>Cloudflare D1 Tables (" . count($tables) . "):</strong></h6>";
            if (empty($tables)) {
                echo "<p class='text-muted mb-2'>No tables found in this D1 database. Click the button below to initialize schema & seed records.</p>";
            } else {
                echo "<div class='mb-3'>";
                foreach ($tables as $t) {
                    $count_res = $conn_test->query("SELECT COUNT(*) FROM `{$t}`");
                    $cnt = db_is_result($count_res) ? $count_res->fetch_row()[0] : 0;
                    echo "<span class='table-badge'><i class='fas fa-table mr-1'></i>{$t} ({$cnt})</span>";
                }
                echo "</div>";
            }
            echo "</div>";

            echo "<div class='d-flex align-items-center flex-wrap' style='gap: 12px;'>";
            echo "<form method='post' class='m-0'>";
            echo "<input type='hidden' name='run_import' value='1'>";
            echo "<button type='submit' class='btn btn-success btn-lg shadow-sm' onclick=\"return confirm('Import schema & seed data into Cloudflare D1 now?');\"><i class='fas fa-file-import mr-1'></i> " . (empty($tables) ? "Import Database Now (1-Click)" : "Re-Import / Sync Seed Data") . "</button>";
            echo "</form>";

            if (!empty($tables)) {
                echo "<a href='login.php' class='btn btn-primary btn-lg shadow-sm'><i class='fas fa-sign-in-alt mr-1'></i> Go to Login Page</a>";
                echo "<form method='post' class='m-0'>";
                echo "<input type='hidden' name='reset_admin' value='1'>";
                echo "<button type='submit' class='btn btn-warning btn-lg shadow-sm' onclick=\"return confirm('Reset admin credentials to admin@admin.com / admin123?');\"><i class='fas fa-key mr-1'></i> Reset Admin Password</button>";
                echo "</form>";
            }
            echo "</div>";

            echo "<div class='cred-box mt-4'>";
            echo "<h6 class='font-weight-bold text-success mb-2'><i class='fas fa-key mr-1'></i> Default Access Credentials</h6>";
            echo "<div class='row'>";
            echo "<div class='col-md-6'>";
            echo "<strong>Administrator:</strong><br>";
            echo "Email / Username: <code>admin@admin.com</code> <i>(or <code>admin</code>)</i><br>";
            echo "Password: <code>admin123</code><br>";
            echo "Status: " . ($admin_exists ? "<span class='badge badge-success'>Verified in D1</span>" : "<span class='badge badge-warning'>Not yet imported</span>");
            echo "</div>";
            echo "<div class='col-md-6'>";
            echo "<strong>Sample User:</strong><br>";
            echo "Email / Username: <code>jsmith@sample.com</code><br>";
            echo "Password: <code>jsmith123</code><br>";
            echo "Role: Subscriber (Type 2)";
            echo "</div>";
            echo "</div>";
            echo "</div>";
        }

        // Form to update Cloudflare D1 credentials anytime
        echo "<div class='card border bg-light mt-4 shadow-sm'>";
        echo "<div class='card-header font-weight-bold bg-white'><i class='fas fa-sync-alt mr-1 text-primary'></i> Update Cloudflare D1 Credentials</div>";
        echo "<div class='card-body'>";
        echo "<form method='post'>";
        echo "<div class='form-row'>";
        echo "<div class='form-group col-md-6'><label>Account ID (CF_ACCOUNT_ID)</label><input type='text' name='cf_account_id' class='form-control' value='" . htmlspecialchars($cf_account) . "' required></div>";
        echo "<div class='form-group col-md-6'><label>D1 Database ID (CF_D1_DATABASE_ID)</label><input type='text' name='cf_d1_database_id' class='form-control' value='" . htmlspecialchars($cf_database) . "' required></div>";
        echo "</div>";
        echo "<div class='form-group'><label>API Token (CF_API_TOKEN)</label><input type='password' name='cf_api_token' class='form-control' placeholder='Enter Cloudflare D1 API Token' required></div>";
        echo "<div class='d-flex flex-wrap' style='gap: 10px;'>";
        echo "<button type='submit' name='save_and_import' class='btn btn-success'><i class='fas fa-save mr-1'></i> Save & Import to Cloudflare D1</button>";
        echo "<button type='submit' name='save_credentials' class='btn btn-primary'><i class='fas fa-plug mr-1'></i> Save & Test Connection</button>";
        echo "</div>";
        echo "</form>";
        echo "</div>";
        echo "</div>";
        ?>
    </div>
    <div class="card-footer bg-light text-center py-2 text-muted" style="font-size: 12px;">
        Music Cloud Community System &bull; Render &amp; Cloudflare D1 Serverless SQLite Ready
    </div>
</div>

</body>
</html>
