<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#2b235e">
    <title>JLD Minerals · Sales workspace</title>
    <meta name="description" content="Customer development, field activity, samples and trials for JLD Minerals.">
    <link rel="icon" href="/crm-workspace/favicon.svg">
    <link rel="stylesheet" href="/css/design-system.css">
    <link rel="stylesheet" href="/crm-workspace/app.css?v=3">
    <link rel="stylesheet" href="/crm-workspace/oms-theme.css?v=10">
    <script>
        window.JLD_CSRF = <?= json_encode($csrf_token ?? '', JSON_UNESCAPED_SLASHES) ?>;
        window.JLD_OMS_HOME = <?= json_encode($oms_home ?? '/dashboard', JSON_UNESCAPED_SLASHES) ?>;
    </script>
</head>
<body>
    <div id="app"></div>
    <div id="overlay"></div>
    <div id="toast" role="status"></div>
    <script type="module" src="/crm-workspace/ui.js?v=10"></script>
</body>
</html>
