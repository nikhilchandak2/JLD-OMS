package com.jldminerals.crm;

import android.Manifest;
import android.annotation.SuppressLint;
import android.app.DownloadManager;
import android.content.ActivityNotFoundException;
import android.content.ContentValues;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.os.Message;
import android.provider.MediaStore;
import android.util.Base64;
import android.view.View;
import android.webkit.CookieManager;
import android.webkit.GeolocationPermissions;
import android.webkit.JavascriptInterface;
import android.webkit.URLUtil;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebView.WebViewTransport;
import android.webkit.WebViewClient;
import android.widget.Button;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.Toast;

import androidx.activity.OnBackPressedCallback;
import androidx.activity.result.ActivityResultLauncher;
import androidx.activity.result.contract.ActivityResultContracts;
import androidx.annotation.Nullable;
import androidx.appcompat.app.AppCompatActivity;
import androidx.browser.customtabs.CustomTabColorSchemeParams;
import androidx.browser.customtabs.CustomTabsIntent;
import androidx.core.content.ContextCompat;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.core.view.WindowInsetsControllerCompat;
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout;

import java.io.File;
import java.io.FileOutputStream;
import java.io.OutputStream;

public class MainActivity extends AppCompatActivity {

    static final String OMS_HOST = "oms.jldminerals.com";
    static final String START_URL = "https://oms.jldminerals.com/crm";
    static final String APP_UA_TOKEN = "JLDCrmApp/1.0";

    private WebView webView;
    private SwipeRefreshLayout swipeRefresh;
    private ProgressBar progressBar;
    private LinearLayout errorView;
    private ValueCallback<Uri[]> filePathCallback;
    private GeolocationPermissions.Callback pendingGeoCallback;
    private String pendingGeoOrigin;
    private boolean pageHadError;

    private final ActivityResultLauncher<String[]> locationPermissionLauncher =
            registerForActivityResult(new ActivityResultContracts.RequestMultiplePermissions(), grants -> {
                if (pendingGeoCallback != null) {
                    boolean granted = Boolean.TRUE.equals(grants.get(Manifest.permission.ACCESS_FINE_LOCATION))
                            || Boolean.TRUE.equals(grants.get(Manifest.permission.ACCESS_COARSE_LOCATION));
                    pendingGeoCallback.invoke(pendingGeoOrigin, granted, false);
                    pendingGeoCallback = null;
                    pendingGeoOrigin = null;
                }
            });

    private final ActivityResultLauncher<Intent> fileChooserLauncher =
            registerForActivityResult(new ActivityResultContracts.StartActivityForResult(), result -> {
                Uri[] uris = WebChromeClient.FileChooserParams.parseResult(result.getResultCode(), result.getData());
                if (filePathCallback != null) {
                    filePathCallback.onReceiveValue(uris);
                    filePathCallback = null;
                }
            });

    @SuppressLint({"SetJavaScriptEnabled", "AddJavascriptInterface"})
    @Override
    protected void onCreate(@Nullable Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        WindowCompat.setDecorFitsSystemWindows(getWindow(), false);
        setContentView(R.layout.activity_main);

        WindowInsetsControllerCompat insetsController =
                WindowCompat.getInsetsController(getWindow(), getWindow().getDecorView());
        if (insetsController != null) {
            insetsController.setAppearanceLightStatusBars(false);
            insetsController.setAppearanceLightNavigationBars(true);
        }

        View rootContainer = findViewById(R.id.rootContainer);
        View contentContainer = findViewById(R.id.contentContainer);
        ViewCompat.setOnApplyWindowInsetsListener(rootContainer, (view, windowInsets) -> {
            Insets bars = windowInsets.getInsets(
                    WindowInsetsCompat.Type.systemBars() | WindowInsetsCompat.Type.displayCutout());
            Insets statusFloor = windowInsets.getInsetsIgnoringVisibility(
                    WindowInsetsCompat.Type.statusBars() | WindowInsetsCompat.Type.displayCutout());
            Insets ime = windowInsets.getInsets(WindowInsetsCompat.Type.ime());

            int topInset = Math.max(bars.top, statusFloor.top);
            rootContainer.setPadding(0, topInset, 0, 0);
            contentContainer.setPadding(
                    bars.left,
                    0,
                    bars.right,
                    Math.max(bars.bottom, ime.bottom));
            return WindowInsetsCompat.CONSUMED;
        });
        ViewCompat.requestApplyInsets(rootContainer);

        webView = findViewById(R.id.webView);
        swipeRefresh = findViewById(R.id.swipeRefresh);
        progressBar = findViewById(R.id.progressBar);
        errorView = findViewById(R.id.errorView);
        Button retryButton = findViewById(R.id.retryButton);

        CookieManager cookieManager = CookieManager.getInstance();
        cookieManager.setAcceptCookie(true);
        cookieManager.setAcceptThirdPartyCookies(webView, true);

        WebSettings settings = webView.getSettings();
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        settings.setDatabaseEnabled(true);
        settings.setGeolocationEnabled(true);
        settings.setLoadWithOverviewMode(true);
        settings.setUseWideViewPort(true);
        settings.setSupportZoom(true);
        settings.setBuiltInZoomControls(true);
        settings.setDisplayZoomControls(false);
        settings.setAllowFileAccess(true);
        settings.setAllowContentAccess(true);
        settings.setMediaPlaybackRequiresUserGesture(true);
        settings.setJavaScriptCanOpenWindowsAutomatically(true);
        settings.setSupportMultipleWindows(true);
        settings.setMixedContentMode(WebSettings.MIXED_CONTENT_COMPATIBILITY_MODE);
        settings.setUserAgentString(settings.getUserAgentString() + " " + APP_UA_TOKEN);

        webView.addJavascriptInterface(new CrmBridge(), "JLDCrmApp");
        webView.setWebViewClient(new CrmWebViewClient());
        webView.setWebChromeClient(new CrmChromeClient());
        webView.setDownloadListener(this::enqueueDownload);
        webView.setOverScrollMode(View.OVER_SCROLL_NEVER);

        swipeRefresh.setColorSchemeResources(R.color.jld_primary, R.color.jld_secondary);
        swipeRefresh.setOnRefreshListener(() -> webView.reload());
        retryButton.setOnClickListener(v -> loadCrm());

        getOnBackPressedDispatcher().addCallback(this, new OnBackPressedCallback(true) {
            @Override
            public void handleOnBackPressed() {
                if (webView.canGoBack()) {
                    webView.goBack();
                } else {
                    setEnabled(false);
                    getOnBackPressedDispatcher().onBackPressed();
                }
            }
        });

        if (handleAuthIntent(getIntent())) {
            return;
        }
        if (savedInstanceState != null) {
            webView.restoreState(savedInstanceState);
        } else {
            loadCrm();
        }
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        handleAuthIntent(intent);
    }

    private boolean handleAuthIntent(@Nullable Intent intent) {
        if (intent == null) {
            return false;
        }
        Uri data = intent.getData();
        if (data == null || !"jldcrm".equals(data.getScheme()) || !"auth".equals(data.getHost())) {
            return false;
        }
        String token = data.getQueryParameter("token");
        String error = data.getQueryParameter("error");
        pageHadError = false;
        errorView.setVisibility(View.GONE);
        webView.setVisibility(View.VISIBLE);
        if (token != null && !token.isEmpty()) {
            webView.loadUrl("https://" + OMS_HOST + "/auth/google/app-exchange?token=" + Uri.encode(token));
            return true;
        }
        if (error != null && !error.isEmpty()) {
            webView.loadUrl("https://" + OMS_HOST + "/login?redirect=%2Fcrm&error=" + Uri.encode(error));
            return true;
        }
        loadCrm();
        return true;
    }

    private void openGoogleSignIn(Uri uri) {
        Uri.Builder builder = uri.buildUpon();
        if (uri.getQueryParameter("app") == null) {
            builder.appendQueryParameter("app", "1");
        }
        if (uri.getQueryParameter("redirect") == null) {
            builder.appendQueryParameter("redirect", "/crm");
        }
        Uri authUri = builder.build();
        try {
            CustomTabColorSchemeParams colors = new CustomTabColorSchemeParams.Builder()
                    .setToolbarColor(ContextCompat.getColor(this, R.color.jld_primary))
                    .build();
            CustomTabsIntent customTabs = new CustomTabsIntent.Builder()
                    .setDefaultColorSchemeParams(colors)
                    .setShowTitle(true)
                    .build();
            customTabs.launchUrl(this, authUri);
        } catch (Exception e) {
            openExternal(authUri);
        }
    }

    private void loadCrm() {
        pageHadError = false;
        errorView.setVisibility(View.GONE);
        webView.setVisibility(View.VISIBLE);
        webView.loadUrl(START_URL);
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        super.onSaveInstanceState(outState);
        webView.saveState(outState);
    }

    @Override
    protected void onPause() {
        webView.onPause();
        CookieManager.getInstance().flush();
        super.onPause();
    }

    @Override
    protected void onResume() {
        super.onResume();
        webView.onResume();
    }

    @Override
    protected void onDestroy() {
        webView.destroy();
        super.onDestroy();
    }

    private boolean isOmsHost(@Nullable String host) {
        return host != null && (host.equals(OMS_HOST) || host.equals("www." + OMS_HOST));
    }

    private boolean isCrmOrAuthPath(Uri uri) {
        String path = uri.getPath();
        if (path == null || path.isEmpty()) {
            path = "/";
        }
        return path.equals("/crm")
                || path.equals("/crm/")
                || path.equals("/login")
                || path.startsWith("/login/")
                || path.equals("/logout")
                || path.equals("/auth/google/app-exchange")
                || path.startsWith("/api/")
                || path.startsWith("/crm-workspace/")
                || path.startsWith("/css/")
                || path.startsWith("/js/")
                || path.startsWith("/assets/");
    }

    private boolean isExternalScheme(@Nullable String scheme) {
        if (scheme == null) {
            return false;
        }
        return scheme.equals("tel")
                || scheme.equals("mailto")
                || scheme.equals("sms")
                || scheme.equals("smsto")
                || scheme.equals("whatsapp")
                || scheme.equals("geo");
    }

    private void openExternal(Uri uri) {
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, uri));
        } catch (ActivityNotFoundException ignored) {
            Toast.makeText(this, "No app can open this link", Toast.LENGTH_SHORT).show();
        }
    }

    private void enqueueDownload(String url, String userAgent, String contentDisposition, String mimeType, long contentLength) {
        try {
            DownloadManager.Request request = new DownloadManager.Request(Uri.parse(url));
            request.setMimeType(mimeType);
            String cookie = CookieManager.getInstance().getCookie(url);
            if (cookie != null) {
                request.addRequestHeader("Cookie", cookie);
            }
            request.addRequestHeader("User-Agent", userAgent);
            request.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
            String fileName = URLUtil.guessFileName(url, contentDisposition, mimeType);
            request.setTitle(fileName);
            request.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, fileName);
            DownloadManager manager = (DownloadManager) getSystemService(DOWNLOAD_SERVICE);
            manager.enqueue(request);
            Toast.makeText(this, "Downloading file…", Toast.LENGTH_SHORT).show();
        } catch (Exception e) {
            openExternal(Uri.parse(url));
        }
    }

    private void saveBase64File(String filename, String mimeType, String base64) {
        try {
            byte[] bytes = Base64.decode(base64, Base64.DEFAULT);
            String safeName = filename == null || filename.trim().isEmpty() ? "jld-crm-file" : filename.replaceAll("[\\\\/]+", "_");
            String type = mimeType == null || mimeType.isEmpty() ? "application/octet-stream" : mimeType;
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                ContentValues values = new ContentValues();
                values.put(MediaStore.Downloads.DISPLAY_NAME, safeName);
                values.put(MediaStore.Downloads.MIME_TYPE, type);
                values.put(MediaStore.Downloads.IS_PENDING, 1);
                Uri uri = getContentResolver().insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values);
                if (uri == null) {
                    throw new IllegalStateException("Could not create download");
                }
                try (OutputStream out = getContentResolver().openOutputStream(uri)) {
                    if (out == null) {
                        throw new IllegalStateException("Could not write download");
                    }
                    out.write(bytes);
                }
                values.clear();
                values.put(MediaStore.Downloads.IS_PENDING, 0);
                getContentResolver().update(uri, values, null, null);
            } else {
                File dir = Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_DOWNLOADS);
                if (!dir.exists() && !dir.mkdirs()) {
                    throw new IllegalStateException("Downloads folder unavailable");
                }
                File target = new File(dir, safeName);
                try (FileOutputStream out = new FileOutputStream(target)) {
                    out.write(bytes);
                }
            }
            Toast.makeText(this, "Saved to Downloads", Toast.LENGTH_SHORT).show();
        } catch (Exception e) {
            Toast.makeText(this, "Could not save file", Toast.LENGTH_SHORT).show();
        }
    }

    private class CrmBridge {
        @JavascriptInterface
        public void saveBase64(String filename, String mimeType, String base64) {
            runOnUiThread(() -> saveBase64File(filename, mimeType, base64));
        }
    }

    private class CrmWebViewClient extends WebViewClient {
        @Override
        public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
            Uri uri = request.getUrl();
            if (isExternalScheme(uri.getScheme())) {
                openExternal(uri);
                return true;
            }
            if (isOmsHost(uri.getHost())) {
                String path = uri.getPath() == null ? "" : uri.getPath();
                if (path.equals("/auth/google") || path.equals("/auth/google/")) {
                    openGoogleSignIn(uri);
                    return true;
                }
                if (!isCrmOrAuthPath(uri)) {
                    view.loadUrl(START_URL);
                    return true;
                }
                return false;
            }
            openExternal(uri);
            return true;
        }

        @Override
        public void onPageFinished(WebView view, String url) {
            swipeRefresh.setRefreshing(false);
            progressBar.setVisibility(View.GONE);
            if (!pageHadError) {
                errorView.setVisibility(View.GONE);
                webView.setVisibility(View.VISIBLE);
            }
            view.evaluateJavascript(
                    "(function(){"
                            + "if(document.getElementById('jld-crm-app-css'))return;"
                            + "var s=document.createElement('style');s.id='jld-crm-app-css';"
                            + "s.textContent='.workspace-switch[href]{display:none!important;}';"
                            + "document.documentElement.appendChild(s);"
                            + "})();",
                    null
            );
        }

        @Override
        public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
            if (request.isForMainFrame()) {
                pageHadError = true;
                swipeRefresh.setRefreshing(false);
                progressBar.setVisibility(View.GONE);
                webView.setVisibility(View.GONE);
                errorView.setVisibility(View.VISIBLE);
            }
        }
    }

    private class CrmChromeClient extends WebChromeClient {
        @Override
        public void onGeolocationPermissionsShowPrompt(String origin, GeolocationPermissions.Callback callback) {
            Uri parsed = origin != null ? Uri.parse(origin) : null;
            if (parsed == null || !isOmsHost(parsed.getHost())) {
                callback.invoke(origin, false, false);
                return;
            }
            boolean hasFine = ContextCompat.checkSelfPermission(MainActivity.this, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED;
            boolean hasCoarse = ContextCompat.checkSelfPermission(MainActivity.this, Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED;
            if (hasFine || hasCoarse) {
                callback.invoke(origin, true, false);
                return;
            }
            if (pendingGeoCallback != null) {
                pendingGeoCallback.invoke(pendingGeoOrigin, false, false);
            }
            pendingGeoOrigin = origin;
            pendingGeoCallback = callback;
            locationPermissionLauncher.launch(new String[]{
                    Manifest.permission.ACCESS_FINE_LOCATION,
                    Manifest.permission.ACCESS_COARSE_LOCATION
            });
        }

        @Override
        public void onProgressChanged(WebView view, int newProgress) {
            if (newProgress >= 100) {
                progressBar.setVisibility(View.GONE);
            } else {
                progressBar.setVisibility(View.VISIBLE);
                progressBar.setProgress(newProgress);
            }
        }

        @Override
        public boolean onShowFileChooser(WebView webView, ValueCallback<Uri[]> callback, FileChooserParams fileChooserParams) {
            if (filePathCallback != null) {
                filePathCallback.onReceiveValue(null);
            }
            filePathCallback = callback;
            Intent intent = fileChooserParams.createIntent();
            intent.addCategory(Intent.CATEGORY_OPENABLE);
            intent.putExtra(Intent.EXTRA_MIME_TYPES, new String[]{
                    "image/*",
                    "application/pdf",
                    "text/plain",
                    "text/csv",
                    "application/vnd.ms-excel",
                    "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
                    "application/msword",
                    "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
                    "*/*"
            });
            try {
                fileChooserLauncher.launch(intent);
            } catch (ActivityNotFoundException e) {
                filePathCallback = null;
                Toast.makeText(MainActivity.this, "No file picker available", Toast.LENGTH_SHORT).show();
                return false;
            }
            return true;
        }

        @Override
        public boolean onCreateWindow(WebView view, boolean isDialog, boolean isUserGesture, Message resultMsg) {
            WebView dummy = new WebView(view.getContext());
            dummy.setWebViewClient(new WebViewClient() {
                @Override
                public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest request) {
                    Uri uri = request.getUrl();
                    if (isExternalScheme(uri.getScheme()) || !isOmsHost(uri.getHost())) {
                        openExternal(uri);
                    } else if (isCrmOrAuthPath(uri)) {
                        view.loadUrl(uri.toString());
                    } else {
                        view.loadUrl(START_URL);
                    }
                    return true;
                }
            });
            WebViewTransport transport = (WebViewTransport) resultMsg.obj;
            transport.setWebView(dummy);
            resultMsg.sendToTarget();
            return true;
        }
    }
}
