<div class="row justify-content-center align-items-center min-vh-100">
    <div class="col-md-6 col-lg-4">
        <div class="card shadow">
            <div class="card-body p-4 p-sm-5">
                <div class="text-center mb-4">
                    <div class="mb-3">
                        <i class="bi bi-gem display-4 text-danger"></i>
                        <h2 class="mt-2 text-primary fw-bold">JLD Minerals</h2>
                    </div>
                    <p class="text-muted mt-2">Operations Management System</p>
                    <p class="text-muted small">Please sign in to continue</p>
                </div>

                <div id="error-container" class="error-message"><?php if (!empty($google_error)): ?><div class="alert alert-danger py-2 px-3 small mb-3" role="alert"><?= htmlspecialchars($google_error) ?></div><?php endif; ?></div>

                <?php if (!empty($google_enabled)):
                    $gParams = [];
                    if (!empty($redirect)) {
                        $gParams['redirect'] = $redirect;
                    }
                    $googleHref = '/auth/google' . (!empty($gParams) ? ('?' . http_build_query($gParams)) : '');
                    $domainHint = !empty($google_domains) ? implode(', ', array_map(fn($d) => '@' . $d, $google_domains)) : 'your company Google account';
                ?>
                <div class="d-grid mb-3">
                    <a href="<?= htmlspecialchars($googleHref) ?>" id="googleSignInBtn" class="btn btn-outline-dark d-flex align-items-center justify-content-center gap-2 py-2 fw-medium" style="border-color:#dadce0;background:#fff;color:#1f1f1f;">
                        <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
                        <span>Continue with Google</span>
                    </a>
                    <div class="text-center text-muted mt-1" style="font-size:0.75rem;">Use your <?= htmlspecialchars($domainHint) ?> account</div>
                </div>
                <div class="d-flex align-items-center my-3">
                    <hr class="flex-grow-1 m-0" style="opacity:.2;">
                    <span class="px-2 text-muted small">or sign in with password</span>
                    <hr class="flex-grow-1 m-0" style="opacity:.2;">
                </div>
                <?php endif; ?>

                <form id="loginForm">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    
                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                            <input type="email" class="form-control" id="email" name="email" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password" required>
                        </div>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary" id="loginBtn">
                            <span class="spinner-border spinner-border-sm d-none" id="loginSpinner"></span>
                            Sign In
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('loginForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const loginBtn = document.getElementById('loginBtn');
    const loginSpinner = document.getElementById('loginSpinner');
    const formData = new FormData(this);
    
    // Show loading state
    loginBtn.disabled = true;
    loginSpinner.classList.remove('d-none');
    
    try {
        const response = await fetch('/api/login', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': formData.get('csrf_token')
            },
            body: JSON.stringify({
                email: formData.get('email'),
                password: formData.get('password')
            })
        });
        
        const data = await response.json();
        
        if (response.ok && data.success) {
            const params = new URLSearchParams(window.location.search);
            const redirect = params.get('redirect');
            const isFuelApp = /JLDFuelApp/.test(navigator.userAgent);
            const isCrmApp = /JLDCrmApp/.test(navigator.userAgent);
            window.location.href = (redirect && redirect.startsWith('/')) ? redirect : (isFuelApp ? '/fuel' : (isCrmApp ? '/crm' : '/dashboard'));
        } else {
            showError(data.error || 'Login failed');
        }
    } catch (error) {
        showError('Network error. Please try again.');
    } finally {
        loginBtn.disabled = false;
        loginSpinner.classList.add('d-none');
    }
});

</script>

