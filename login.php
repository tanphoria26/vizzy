
<?php
require_once 'config.php';
require_guest($pdo);

$pageTitle = 'Log in';
$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter a valid email address and password.';
    } else {
        $stmt = $pdo->prepare('SELECT id, password FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            redirect('dashboard.php');
        }

        $error = 'Incorrect email or password.';
    }
}

require 'partials_header.php';
?>



<link rel="stylesheet" href="styles/login.css">

<style>
/* Keep login page centered */
.container {
    width: min(100% - 36px, 1040px) !important;
    max-width: 1040px !important;
    margin-left: auto !important;
    margin-right: auto !important;
}

.topbar .brand img {
    content: url("vizzy-logo.jpeg");
}

/* Cards and panels */
.auth-card,
.content-card,
.welcome-panel {
    background: rgba(255, 255, 255, .97);
    border: 1px solid var(--line);
    border-radius: 24px;
    box-shadow: var(--shadow);
}

.auth-card {
    width: 100%;
    margin: 0;
    padding: clamp(28px, 3vw, 40px);
    border: 1px solid rgba(255, 255, 255, .9);
    border-radius: 22px;
    background: linear-gradient(145deg, rgba(255, 255, 255, .99), rgba(255, 249, 252, .97));
    box-shadow: 0 20px 54px rgba(84, 39, 59, .12);
}

.login-stage {
    position: relative;
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(340px, 410px);
    align-items: center;
    gap: clamp(32px, 6vw, 76px);
    width: min(100%, 1040px);
    min-height: 590px;
    margin: 0 auto;
    padding: clamp(28px, 5vw, 58px);
    overflow: hidden;
    border: 1px solid rgba(189, 100, 137, .18);
    border-radius: 30px;
    background:
        radial-gradient(ellipse at 10% 8%, rgba(255, 216, 234, .92), transparent 43%),
        radial-gradient(ellipse at 88% 90%, rgba(224, 215, 255, .64), transparent 47%),
        linear-gradient(130deg, #fff 8%, #fff5fa 57%, #f5f1ff 100%);
    box-shadow: 0 26px 75px rgba(84, 39, 59, .1);
}

.login-stage::before {
    position: absolute;
    top: 0;
    right: 8%;
    left: 8%;
    height: 3px;
    border-radius: 0 0 8px 8px;
    background: linear-gradient(90deg, #e99cbb, #bd6489 52%, #9c83d0);
    content: "";
}

.login-showcase {
    display: flex;
    flex-direction: column;
    gap: 34px;
    min-width: 0;
}

.login-showcase-copy .eyebrow {
    display: inline-flex;
    width: fit-content;
    margin: 0 0 14px;
    padding: 7px 10px;
    border-radius: 999px;
    background: linear-gradient(100deg, #fff0f6, #f1edff);
    color: #a95076;
}

.login-showcase-copy h2 {
    max-width: 440px;
    margin: 0 0 14px;
    color: #382631;
    font-size: clamp(30px, 4vw, 43px);
    line-height: 1.12;
    letter-spacing: -1.3px;
    background: linear-gradient(110deg, #382631 5%, #8f315c 58%, #a175bd 100%);
    background-clip: text;
    -webkit-text-fill-color: transparent;
}

.login-showcase-copy > p:last-child {
    max-width: 410px;
    margin: 0;
    color: #907d87;
    font-size: 15px;
    line-height: 1.7;
}

.dashboard-preview {
    width: 100%;
    padding: 10px;
    border: 1px solid rgba(255, 255, 255, .85);
    border-radius: 18px;
    background: linear-gradient(145deg, rgba(255, 255, 255, .96), rgba(255, 248, 252, .9));
    box-shadow: 0 16px 38px rgba(84, 39, 59, .11);
}

.dashboard-preview svg {
    display: block;
    width: 100%;
    height: auto;
}

.content-card {
    width: 100%;
    padding: clamp(24px, 4vw, 38px);
}

.welcome-panel {
    padding: clamp(28px, 5vw, 52px);
    background: linear-gradient(120deg, #fff 35%, #fff0f6 100%);
}

.mini-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-top: 20px;
}

.mini-card {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 22px;
    color: var(--ink);
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 17px;
    box-shadow: 0 8px 25px rgba(126, 35, 75, .04);
}

.mini-card span:last-child {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.5;
}

.mini-icon {
    color: var(--wine);
    font-size: 24px;
}

@media (max-width: 760px) {
    .login-stage {
        grid-template-columns: 1fr;
        gap: 28px;
        min-height: 0;
        padding: clamp(24px, 5vw, 40px);
    }

    .auth-card {
        max-width: 520px;
        justify-self: center;
    }

    .login-showcase {
        gap: 20px;
    }
}

@media (max-width: 600px) {
    .login-stage {
        padding: 28px 20px;
        border-radius: 24px;
    }

    .login-showcase-copy h2 {
        max-width: 360px;
        font-size: 32px;
    }

    .mini-grid {
        grid-template-columns: 1fr;
    }
}

@media (min-width: 761px) and (max-width: 900px) {
    .login-stage {
        grid-template-columns: minmax(0, 1fr) minmax(300px, 360px);
        gap: 28px;
        padding: 32px;
    }
}
</style>

<div class="login-stage">
    <section class="login-showcase" aria-label="VIZZY analytics preview">
        <div class="login-showcase-copy">
            <p class="eyebrow">ANALYTICS, MADE CLEAR</p>
            <h2>See the story behind your data.</h2>
            <p>Bring your key metrics together in one simple, beautiful dashboard.</p>
        </div>

        <div class="dashboard-preview" aria-hidden="true">
            <svg viewBox="0 0 600 370" fill="none" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <linearGradient id="dashboardSurface" x1="42" y1="1" x2="558" y2="369" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#fff"/>
                        <stop offset="1" stop-color="#fff9fc"/>
                    </linearGradient>
                    <linearGradient id="dashboardAccent" x1="156" y1="319" x2="402" y2="253" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#d96f9d"/>
                        <stop offset="1" stop-color="#8f74c5"/>
                    </linearGradient>
                    <linearGradient id="dashboardBar" x1="449" y1="278" x2="530" y2="278" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#d96f9d"/>
                        <stop offset="1" stop-color="#a779c5"/>
                    </linearGradient>
                    <linearGradient id="dashboardChartFill" x1="279" y1="253" x2="279" y2="326" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#d96f9d" stop-opacity=".2"/>
                        <stop offset="1" stop-color="#d96f9d" stop-opacity="0"/>
                    </linearGradient>
                </defs>
                <rect x="1" y="1" width="598" height="368" rx="15" fill="url(#dashboardSurface)" stroke="#eee5ea"/>
                <path d="M1 57H599" stroke="#f0e8ed"/>
                <circle cx="23" cy="29" r="4" fill="#bd6489"/>
                <circle cx="39" cy="29" r="4" fill="#ead5df"/>
                <circle cx="55" cy="29" r="4" fill="#ead5df"/>
                <path d="M77 29H135" stroke="#d9c8d1" stroke-width="5" stroke-linecap="round"/>
                <path d="M1 58H116V369H1V58Z" fill="#fdf9fb"/>
                <rect x="18" y="79" width="80" height="27" rx="7" fill="url(#dashboardChartFill)"/>
                <circle cx="31" cy="92.5" r="4" fill="#bd6489"/>
                <path d="M43 92H83" stroke="url(#dashboardAccent)" stroke-width="4" stroke-linecap="round"/>
                <path d="M30 127H78M30 151H78M30 175H66M30 199H78M30 223H61" stroke="#e8dce3" stroke-width="5" stroke-linecap="round"/>
                <text x="136" y="87" fill="#493441" font-family="Arial, sans-serif" font-size="15" font-weight="700">Overview</text>
                <text x="136" y="105" fill="#a28d99" font-family="Arial, sans-serif" font-size="8">Your business at a glance</text>
                <rect x="504" y="74" width="75" height="23" rx="6" fill="#fff7fa" stroke="#f0e4ea"/>
                <text x="520" y="89" fill="#8b6d7c" font-family="Arial, sans-serif" font-size="8">This month</text>
                <rect x="136" y="121" width="133" height="63" rx="9" fill="#fff" stroke="#f0e8ed"/>
                <rect x="281" y="121" width="133" height="63" rx="9" fill="#fff" stroke="#f0e8ed"/>
                <rect x="426" y="121" width="153" height="63" rx="9" fill="#fff" stroke="#f0e8ed"/>
                <text x="148" y="139" fill="#a28d99" font-family="Arial, sans-serif" font-size="8">TOTAL REVENUE</text>
                <text x="148" y="162" fill="#493441" font-family="Arial, sans-serif" font-size="17" font-weight="700">$24,580</text>
                <text x="225" y="162" fill="#a95076" font-family="Arial, sans-serif" font-size="8">+12.8%</text>
                <text x="293" y="139" fill="#a28d99" font-family="Arial, sans-serif" font-size="8">ACTIVE USERS</text>
                <text x="293" y="162" fill="#493441" font-family="Arial, sans-serif" font-size="17" font-weight="700">1,429</text>
                <text x="362" y="162" fill="#a95076" font-family="Arial, sans-serif" font-size="8">+8.2%</text>
                <text x="438" y="139" fill="#a28d99" font-family="Arial, sans-serif" font-size="8">CONVERSION</text>
                <text x="438" y="162" fill="#493441" font-family="Arial, sans-serif" font-size="17" font-weight="700">6.24%</text>
                <text x="136" y="207" fill="#493441" font-family="Arial, sans-serif" font-size="10" font-weight="700">Revenue trend</text>
                <text x="136" y="220" fill="#a28d99" font-family="Arial, sans-serif" font-size="7">Monthly performance</text>
                <rect x="136" y="230" width="287" height="119" rx="9" fill="#fff" stroke="#f0e8ed"/>
                <path d="M155 261H405M155 288H405M155 315H405" stroke="#f3edf1"/>
                <path d="M156 319L195 300L234 307L273 274L312 283L351 253L402 265V326H156Z" fill="url(#dashboardChartFill)"/>
                <path d="M156 319L195 300L234 307L273 274L312 283L351 253L402 265" stroke="url(#dashboardAccent)" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                <circle cx="273" cy="274" r="4" fill="#fff" stroke="#bd6489" stroke-width="2"/>
                <circle cx="351" cy="253" r="4" fill="#fff" stroke="#bd6489" stroke-width="2"/>
                <text x="156" y="338" fill="#b09eaa" font-family="Arial, sans-serif" font-size="7">JAN</text>
                <text x="231" y="338" fill="#b09eaa" font-family="Arial, sans-serif" font-size="7">FEB</text>
                <text x="307" y="338" fill="#b09eaa" font-family="Arial, sans-serif" font-size="7">MAR</text>
                <text x="382" y="338" fill="#b09eaa" font-family="Arial, sans-serif" font-size="7">APR</text>
                <rect x="435" y="230" width="144" height="119" rx="9" fill="#fff" stroke="#f0e8ed"/>
                <text x="449" y="250" fill="#493441" font-family="Arial, sans-serif" font-size="9" font-weight="700">Top channels</text>
                <text x="449" y="271" fill="#8e7a86" font-family="Arial, sans-serif" font-size="8">Organic search</text>
                <rect x="449" y="278" width="113" height="5" rx="2.5" fill="#f3e8ee"/>
                <rect x="449" y="278" width="81" height="5" rx="2.5" fill="url(#dashboardBar)"/>
                <text x="449" y="300" fill="#8e7a86" font-family="Arial, sans-serif" font-size="8">Social media</text>
                <rect x="449" y="307" width="113" height="5" rx="2.5" fill="#f3e8ee"/>
                <rect x="449" y="307" width="58" height="5" rx="2.5" fill="url(#dashboardBar)"/>
                <text x="449" y="329" fill="#8e7a86" font-family="Arial, sans-serif" font-size="8">Referral</text>
                <rect x="449" y="336" width="113" height="5" rx="2.5" fill="#f3e8ee"/>
                <rect x="449" y="336" width="39" height="5" rx="2.5" fill="url(#dashboardBar)"/>
            </svg>
        </div>
    </section>

    <section class="auth-card">

        <p class="eyebrow">WELCOME BACK</p>

        <h1>Log in to VIZZY</h1>

        <p class="muted">
            Enter your account details to continue.
        </p>

        <?php if ($error): ?>
            <div class="alert error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <?php show_flash(); ?>

        <form method="post">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <label>Email address</label>

            <input
                type="email"
                name="email"
                value="<?= e($email) ?>"
                required
                autocomplete="email"
            >

            <label>Password</label>

            <input
                type="password"
                name="password"
                required
                autocomplete="current-password"
            >

            <div class="form-row right">
                <a href="forgot_password.php">Forgot password?</a>
            </div>

            <button class="btn" type="submit">
                Log in
            </button>

        </form>

        <p class="auth-switch">
            New to VIZZY?
            <a href="register.php">Create an account</a>
        </p>

    </section>
</div>

<?php require 'partials_footer.php'; ?>

