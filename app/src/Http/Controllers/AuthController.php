<?php
declare(strict_types=1);

namespace Ilmu\Http\Controllers;

use Ilmu\Http\Request;
use Ilmu\Http\Response;
use Ilmu\Http\View;
use Ilmu\Config;
use Ilmu\Infra\Db\Repo;
use Ilmu\Infra\Mail\SmtpMailer;
use Ilmu\Services\AuthService;
use Ilmu\Services\SessionService;

final class AuthController
{
    private const REMEMBER = 'ilmu_user';

    public function __construct(
        private readonly Repo $repo,
        private readonly AuthService $auth,
        private readonly SessionService $sessions
    ) {
    }

    /** Login/register page. */
    public function loginForm(Request $request): void
    {
        // A signed-in visitor should never see a second sign-up form (that is
        // what caused the "email already has an account" dead end).
        if ($this->currentUser($request) !== null) {
            Response::redirect('/account?already=1');
            return;
        }
        $user = null;
        $mode = ($request->query['mode'] ?? 'login') === 'register' ? 'register' : 'login';
        // OTP/email confirmation feature is disabled by product decision.
        $mailConfirmation = false;
        $errorKey = (string) ($request->query['error'] ?? '');
        // When email confirmation is off, stale verification URLs must not
        // show OTP/confirmation messaging. The account is already usable.
        if (!$mailConfirmation && in_array($errorKey, ['unverified', 'code'], true)) {
            $errorKey = '';
        }
        $error = null;
        if ($errorKey !== '') {
            $errors = [
                'wrong' => 'Email or password is not right. Try again.',
                'taken' => 'That email already has an account. Sign in instead.',
                'password' => 'Passwords must be at least 8 characters.',
                'email' => 'That does not look like an email address.',
                'expired' => 'This link expired. Sign in with your password.',
                'unverified' => 'Please confirm your email address before signing in.',
                'register' => 'We could not create that account. Please try again.',
                'code' => 'That confirmation code is not right or has expired. Try again or resend the email.',
            ];
            $error = $errors[$errorKey] ?? null;
        }
        $registered = ($request->query['registered'] ?? '') !== '';
        $verify = $mailConfirmation ? (string) ($request->query['verify'] ?? '') : '';
        $resendEmail = trim((string) ($request->query['email'] ?? ''));
        $emailLabel = $resendEmail !== '' ? $resendEmail : 'your email address';
        $verifyMessage = null;
        $verifyTone = 'info';
        switch ($verify) {
            case 'sent':
                $verifyMessage = 'Account created. We sent a confirmation link to ' . $emailLabel . '. Check your inbox and the spam/junk folder, then tap the link before signing in.';
                $verifyTone = 'success';
                break;
            case 'resent':
                $verifyMessage = 'A new confirmation link was sent to ' . $emailLabel . '. Check your inbox and spam/junk folder.';
                $verifyTone = 'success';
                break;
            case 'mail_failed':
                $verifyMessage = 'We could not send the confirmation email to ' . $emailLabel . '. Check your spam folder, then resend below. If it still fails, the mail settings need attention.';
                $verifyTone = 'danger';
                break;
            case 'invalid':
                $verifyMessage = 'That confirmation link is invalid or has expired. If you already confirmed this email, just sign in. Otherwise request a new link or use the code below.';
                $verifyTone = 'warn';
                break;
        }
        $showError = $mailConfirmation ? (string) ($request->query['error'] ?? '') : '';
        $showResend = $mailConfirmation && (
            in_array($verify, ['sent', 'resent', 'mail_failed', 'invalid'], true)
            || in_array($showError, ['unverified', 'code'], true)
        );
        View::render('auth/login', [
            'title' => $mode === 'register' ? 'Create your account' : 'Sign in',
            'signedInEmail' => $user !== null ? (string) $user['email'] : null,
            'session' => null,
            'step' => 0,
            'mode' => $mode,
            'error' => $error,
            'registered' => $registered,
            'verifyMessage' => $verifyMessage,
            'verifyTone' => $verifyTone,
            'resendEmail' => $resendEmail,
            'showResend' => $showResend,
            'mailConfirmation' => $mailConfirmation,
            'prefillEmail' => $resendEmail,
            'next' => $this->safeNext((string) ($request->query['next'] ?? '')),
            'flash' => null,
        ]);
    }

    public function register(Request $request): void
    {
        if ($this->currentUser($request) !== null) {
            Response::redirect('/account?already=1');
            return;
        }
        $email = trim((string) ($request->post['email'] ?? ''));
        $password = (string) ($request->post['password'] ?? '');
        $name = trim((string) ($request->post['name'] ?? ''));
        try {
            $result = $this->auth->register($email, $password, $name, $this->sessions->workspaceId($request));
        } catch (\Throwable $e) {
            $code = $e->getMessage();
            $map = ['E_TAKEN' => 'taken', 'E_PASSWORD' => 'password', 'E_EMAIL' => 'email'];
            $error = $map[$code] ?? 'register';
            Response::redirect('/auth/login?mode=register&error=' . $error . '&email=' . urlencode($email));
            return;
        }
        $user = $result['user'];
        // Email/OTP confirmation is intentionally disabled. A valid email is
        // enough; mark the account usable and sign in immediately.
        $this->auth->markVerified((int) $user['id']);
        $this->establish($request, $user, !empty($request->post['remember']));
        if (!empty($request->post['connect_dropbox'])) {
            Response::redirect('/dropbox/connect');
            return;
        }
        Response::redirect('/onboarding');
    }
    public function login(Request $request): void
    {
        if ($this->currentUser($request) !== null) {
            Response::redirect('/account?already=1');
            return;
        }
        $email = trim((string) ($request->post['email'] ?? ''));
        $password = (string) ($request->post['password'] ?? '');
        $user = $this->auth->login($email, $password, $this->sessions->workspaceId($request));
        if ($user === null) {
            Response::redirect('/auth/login?error=wrong');
            return;
        }
        if (!$this->auth->isVerified($user)) {
            $this->auth->markVerified((int) $user['id']);
        }
        $this->establish($request, $user, !empty($request->post['remember']));
        $next = $this->safeNext((string) ($request->post['next'] ?? ''));
        Response::redirect($next !== '' ? $next : '/');
    }

    /** Confirm an email link and sign the user in. */
    public function verifyEmail(Request $request): void
    {
        $token = (string) ($request->query['token'] ?? '');
        $user = $this->auth->verifyEmail($token);
        if ($user === null) {
            Response::redirect('/auth/login?verify=invalid');
            return;
        }
        $this->establish($request, $user, true);
        Response::redirect('/onboarding?verified=1');
    }

    public function verifyWithCode(Request $request): void
    {
        $email = trim((string) ($request->post['email'] ?? ''));
        $code = trim((string) ($request->post['code'] ?? ''));
        $user = $this->auth->verifyCode($email, $code);
        if ($user === null) {
            Response::redirect('/auth/login?error=code&email=' . urlencode($email));
            return;
        }
        $this->establish($request, $user, true);
        Response::redirect('/onboarding?verified=1');
    }

    /** Resend the confirmation link. Always answers generically. */
    public function resendVerification(Request $request): void
    {
        $email = trim((string) ($request->post['email'] ?? ''));
        $mailer = new SmtpMailer($this->repo);
        $user = $email !== '' ? $this->auth->userByEmail($email) : null;
        $status = 'resent';
        if ($user !== null
            && !$this->auth->isVerified($user)
            && $mailer->enabled()
            && $this->auth->canResend((int) $user['id'])) {
            try {
                $this->sendConfirmation($request, $user);
            } catch (\Throwable $e) {
                error_log('Resend confirmation email failed: ' . $e->getMessage());
                $this->repo->setSetting('smtp_last_error', mb_substr($e->getMessage(), 0, 500));
                $status = 'mail_failed';
            }
        }
        Response::redirect('/auth/login?verify=' . $status . '&email=' . urlencode($email));
    }

    public function logout(Request $request): void
    {
        $user = $this->currentUser($request);
        if ($user !== null) {
            $this->auth->logout((int) $user['id']);
        }
        setcookie(self::REMEMBER, '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        $this->sessions->clearCookie();
        setcookie(SessionService::WORKSPACE, '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        Response::redirect('/?loggedout=1');
    }

    private function safeNext(string $next): string
    {
        $next = trim($next);
        if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//') || str_contains($next, ':')) {
            return '';
        }
        return $next;
    }

    /** @return array<string,mixed>|null */
    public function currentUser(Request $request): ?array
    {
        $token = $_COOKIE[self::REMEMBER] ?? '';
        if (!is_string($token) || $token === '') {
            return null;
        }
        $user = $this->auth->userByToken($token);
        if ($user === null) {
            return null;
        }
        // keep the current session cookie pointed at the user's workspace
        return $user;
    }

    /** Build and send the confirmation email. */
    private function sendConfirmation(Request $request, array $user): void
    {
        $mailer = new SmtpMailer($this->repo);
        $verification = $this->auth->createVerification((int) $user['id'], (string) $user['email']);
        $token = (string) $verification['token'];
        $code = (string) $verification['code'];
        $link = $this->verificationUrl($request, $token);
        $app = Config::get('APP_NAME', 'Rakota') ?: 'Rakota';
        $safeApp = htmlspecialchars($app, ENT_QUOTES, 'UTF-8');
        $safeLink = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
        $name = trim((string) ($user['display_name'] ?? ''));
        $greeting = $name !== '' ? 'Hi ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',' : 'Hi,';
        $html = '<div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;color:#1d2433">'
            . '<h2 style="margin:0 0 16px;font-size:22px">Confirm your email</h2>'
            . '<p style="margin:0 0 12px">' . $greeting . '</p>'
            . '<p style="margin:0 0 8px">Tap the button below to confirm your email for <strong>' . $safeApp . '</strong>.</p>'
            . '<p style="margin:0 0 22px"><a href="' . $safeLink . '" style="display:inline-block;background:#2456A6;color:#fff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600">Confirm my email</a></p>'
            . '<p style="margin:0 0 6px;font-size:13px;color:#5c6779">Or enter this 6-digit confirmation code:</p>'
            . '<p style="margin:0 0 18px;font-size:30px;line-height:1.2;letter-spacing:8px;font-weight:700;color:#1d2433">' . $code . '</p>'
            . '<p style="margin:0 0 8px;font-size:13px;color:#5c6779">You can also paste this link into your browser:</p>'
            . '<p style="margin:0 0 18px;font-size:13px;word-break:break-all"><a href="' . $safeLink . '">' . $safeLink . '</a></p>'
            . '<p style="margin:0;font-size:12px;color:#7b8494">The link works for 48 hours. If you did not create an account, you can ignore this email.</p>'
            . '</div>';
        $text = "Confirm your {$app} email.\n\nYour 6-digit code: {$code}\n\nOr open this link:\n{$link}\n\nThe link works for 48 hours. If you did not create an account, ignore this email.";
        $mailer->send((string) $user['email'], 'Confirm your ' . $app . ' account', $html, $text);
    }

    private function verificationUrl(Request $request, string $token): string
    {
        $base = rtrim(Config::get('APP_URL', ''), '/');
        if ($base === '') {
            // SERVER_NAME cannot be spoofed with a Host header, unlike HTTP_HOST.
            $host = trim((string) ($_SERVER['SERVER_NAME'] ?? ''));
            if ($host === '') {
                $host = 'localhost';
            }
            $base = ($request->isSecure() ? 'https://' : 'http://') . $host;
        }
        return $base . '/auth/verify?token=' . urlencode($token);
    }

    /** Bind the browser to the user's stable workspace and set remember cookie. */
    private function establish(Request $request, array $user, bool $remember): void
    {
        // point this browser at the user's workspace from now on
        $ws = (string) $user['workspace_id'];
        setcookie(SessionService::WORKSPACE, $ws, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => $request->isSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[SessionService::WORKSPACE] = $ws;
        // Keep the account on its most recent live semester, so the header keeps
        // the semester navigation instead of collapsing right after sign-in.
        $latest = null;
        foreach ($this->repo->semesters($ws) as $semester) {
            if ((int) ($semester['expires_at'] ?? 0) > time()) {
                $latest = $semester;
                break;
            }
        }
        if ($latest !== null) {
            $this->repo->updateSession((string) $latest['id'], ['last_opened_at' => time()]);
            $this->sessions->setCookie((string) $latest['id'], (int) $latest['expires_at'], $request->isSecure());
        } else {
            $this->sessions->clearCookie();
        }
        // Always keep an identity token for this browser. "Remember me" only
        // changes whether the cookie survives a browser restart.
        $ttl = $remember ? 3600 * 24 * 14 : 3600 * 12;
        $token = $this->auth->issueToken((string) $user['email'], 'remember', $ttl);
        $cookie = [
            'path' => '/',
            'secure' => $request->isSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
        if ($remember) {
            $cookie['expires'] = time() + 3600 * 24 * 14;
        }
        setcookie(self::REMEMBER, $token, $cookie);
    }
}
