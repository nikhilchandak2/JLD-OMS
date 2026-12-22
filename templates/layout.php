<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=5.0, user-scalable=yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <title><?= htmlspecialchars($title ?? 'JLD Minerals - Operations Management System') ?></title>
    <link href="/js/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="/js/vendor/bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
    <link href="/js/vendor/select2/select2.min.css" rel="stylesheet" />
    <link href="/js/vendor/select2/select2-bootstrap-5-theme.min.css" rel="stylesheet" />
    <link href="/css/design-system.css" rel="stylesheet">
    <style>
        /* Layout & components – design tokens live in /css/design-system.css */

        /* Card styling */
        .card {
            border: none;
            border-radius: 0.75rem;
            box-shadow: var(--jld-shadow);
            background: var(--jld-white);
        }
        
        .card-header {
            background: var(--jld-white);
            border-bottom: 1px solid var(--jld-border);
            font-weight: 600;
            color: var(--jld-primary);
            padding: 1.25rem 1.5rem;
            border-radius: 0.75rem 0.75rem 0 0 !important;
        }
        
        .card-body {
            padding: 1.5rem;
        }
        
        /* Table styling */
        .table {
            margin-bottom: 0;
        }
        
        .table thead th {
            background-color: var(--jld-light-gray);
            color: var(--jld-primary);
            font-weight: 600;
            border-bottom: 2px solid var(--jld-border);
            padding: 1rem 0.75rem;
            border-top: none;
        }
        
        .table tbody td {
            padding: 1rem 0.75rem;
            vertical-align: middle;
            border-bottom: 1px solid var(--jld-border);
        }
        
        .table tbody tr:hover {
            background-color: rgba(43, 35, 94, 0.02);
        }
        
        /* Form styling */
        .form-control, .form-select {
            border: 1px solid var(--jld-border);
            border-radius: 0.5rem;
            padding: 0.75rem 1rem;
            font-weight: 400;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--jld-primary);
            box-shadow: 0 0 0 0.2rem rgba(43, 35, 94, 0.25);
        }
        
        .form-label {
            font-weight: 500;
            color: var(--jld-primary);
            margin-bottom: 0.5rem;
        }
        
        /* Badge styling */
        .badge {
            font-weight: 500;
            padding: 0.5rem 0.75rem;
            border-radius: 0.375rem;
        }
        
        .badge.bg-warning {
            background-color: #ffc107 !important;
            color: #000;
        }
        
        .badge.bg-success {
            background-color: #198754 !important;
        }
        
        .badge.bg-info {
            background-color: #0dcaf0 !important;
            color: #000;
        }
        
        .badge.bg-secondary {
            background-color: var(--jld-gray) !important;
        }
        
        .badge.bg-danger {
            background-color: var(--jld-secondary) !important;
        }
        
        /* Alert styling */
        .alert {
            border: none;
            border-radius: 0.5rem;
            font-weight: 500;
        }
        
        .alert-success {
            background-color: rgba(25, 135, 84, 0.1);
            color: #0f5132;
            border-left: 4px solid #198754;
        }
        
        .alert-danger {
            background-color: rgba(237, 29, 37, 0.1);
            color: #721c24;
            border-left: 4px solid var(--jld-secondary);
        }
        
        .alert-info {
            background-color: rgba(43, 35, 94, 0.1);
            color: var(--jld-primary);
            border-left: 4px solid var(--jld-primary);
        }
        
        /* Button styling */
        .btn {
            font-weight: 500;
            border-radius: 0.5rem;
            padding: 0.625rem 1.25rem;
            transition: all 0.2s ease;
        }
        
        .btn-sm {
            padding: 0.375rem 0.75rem;
            font-size: 0.875rem;
        }
        
        .btn-outline-primary {
            color: var(--jld-primary);
            border-color: var(--jld-primary);
        }
        
        .btn-outline-primary:hover {
            background-color: var(--jld-primary);
            border-color: var(--jld-primary);
        }
        
        .btn-outline-danger {
            color: var(--jld-secondary);
            border-color: var(--jld-secondary);
        }
        
        .btn-outline-danger:hover {
            background-color: var(--jld-secondary);
            border-color: var(--jld-secondary);
        }
        
        .btn-outline-warning {
            color: #fd7e14;
            border-color: #fd7e14;
        }
        
        .btn-outline-warning:hover {
            background-color: #fd7e14;
            border-color: #fd7e14;
        }
        
        /* Main content area */
        .main-content {
            padding: 2rem;
        }
        
        /* Page header */
        .page-header {
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--jld-border);
        }
        
        .page-title {
            color: var(--jld-primary);
            font-weight: 700;
            margin-bottom: 0.5rem;
        }
        
        .page-subtitle {
            color: var(--jld-gray);
            font-weight: 400;
            margin-bottom: 0;
        }
        
        /* CRM – professional dashboard & funnel */
        .crm-kpi-card {
            border-radius: 0.75rem;
            border: none;
            box-shadow: 0 1px 3px rgba(43, 35, 94, 0.08);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .crm-kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(43, 35, 94, 0.12);
        }
        .crm-kpi-card .kpi-value {
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--jld-primary);
            letter-spacing: -0.02em;
        }
        .crm-kpi-card .kpi-label {
            font-size: 0.8125rem;
            font-weight: 500;
            color: var(--jld-gray);
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .crm-nav-tile {
            display: block;
            padding: 1.5rem;
            border-radius: 0.75rem;
            border: 1px solid var(--jld-border);
            background: var(--jld-white);
            color: inherit;
            text-decoration: none;
            transition: all 0.2s ease;
            box-shadow: 0 1px 3px rgba(43, 35, 94, 0.06);
        }
        .crm-nav-tile:hover {
            border-color: var(--jld-primary);
            background: rgba(43, 35, 94, 0.03);
            color: var(--jld-primary);
            box-shadow: 0 4px 12px rgba(43, 35, 94, 0.1);
        }
        .crm-nav-tile .tile-icon {
            width: 3rem;
            height: 3rem;
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 0.75rem;
        }
        .crm-nav-tile .tile-title { font-weight: 600; font-size: 1rem; }
        .crm-nav-tile .tile-desc { font-size: 0.8125rem; color: var(--jld-gray); margin-top: 0.25rem; }
        /* Funnel board – 5 equal columns (Sampling, Technical Support, Re-Sampling, Trial Order, Closed) */
        .crm-funnel-board {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 1rem;
            overflow-x: auto;
            padding-bottom: 0.5rem;
            min-height: 420px;
        }
        .crm-funnel-column {
            border-radius: 0.75rem;
            background: var(--jld-light-gray);
            border: 1px solid var(--jld-border);
            display: flex;
            flex-direction: column;
            max-height: calc(100vh - 220px);
            min-width: 0;
        }
        .crm-funnel-column-header {
            padding: 1rem 1.25rem;
            border-radius: 0.75rem 0.75rem 0 0;
            font-weight: 600;
            font-size: 0.875rem;
            color: #fff;
            flex-shrink: 0;
        }
        .crm-funnel-column-meta {
            padding: 0.5rem 1.25rem 0.75rem;
            font-size: 0.75rem;
            color: var(--jld-gray);
            border-top: 1px solid var(--jld-border);
            flex-shrink: 0;
            margin-top: auto;
        }
        .crm-funnel-column-cards {
            flex: 1;
            overflow-y: auto;
            padding: 0.5rem;
            min-height: 0;
        }
        .crm-company-card {
            background: var(--jld-white);
            border: 1px solid var(--jld-border);
            border-radius: 0.5rem;
            padding: 0.75rem 1rem;
            margin-bottom: 0.5rem;
            cursor: pointer;
            transition: all 0.15s ease;
            text-decoration: none;
            color: inherit;
            display: block;
        }
        .crm-company-card:hover {
            border-color: var(--jld-primary);
            box-shadow: 0 2px 8px rgba(43, 35, 94, 0.12);
        }
        .crm-company-card.dragging {
            opacity: 0.6;
            transform: scale(0.99);
        }
        .crm-funnel-column-cards.drag-over {
            outline: 2px dashed rgba(43, 35, 94, 0.55);
            background: rgba(43, 35, 94, 0.02);
        }
        .crm-company-card .company-name { font-weight: 600; font-size: 0.875rem; margin-bottom: 0.25rem; }
        .crm-company-card .company-meta { font-size: 0.75rem; color: var(--jld-gray); }
        .crm-company-card .company-value { font-size: 0.8125rem; font-weight: 600; color: var(--jld-primary); margin-top: 0.35rem; }
        
        /* Company profile page */
        .crm-profile-hero {
            background: linear-gradient(135deg, var(--jld-primary) 0%, #1e1a4a 100%);
            border-radius: 0.75rem;
            padding: 1.5rem 1.75rem;
            color: #fff;
            margin-bottom: 1.5rem;
        }
        .crm-profile-hero .profile-name { font-size: 1.5rem; font-weight: 700; margin-bottom: 0.25rem; letter-spacing: -0.02em; }
        .crm-profile-hero .profile-meta { opacity: 0.9; font-size: 0.9375rem; }
        .crm-profile-hero .profile-meta i { opacity: 0.85; margin-right: 0.35rem; }
        .crm-profile-hero .btn-light { font-weight: 500; border-radius: 0.5rem; }
        .crm-glance-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        .crm-glance-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.4rem 0.75rem;
            background: var(--jld-light-gray);
            border: 1px solid var(--jld-border);
            border-radius: 2rem;
            font-size: 0.8125rem;
            color: var(--jld-dark-gray);
        }
        .crm-glance-pill .pill-label { color: var(--jld-gray); font-weight: 500; }
        .crm-profile-section {
            border-radius: 0.75rem;
            border: 1px solid var(--jld-border);
            background: var(--jld-white);
            overflow: hidden;
            margin-bottom: 1rem;
        }
        .crm-profile-section-title {
            padding: 0.75rem 1.25rem;
            background: var(--jld-light-gray);
            font-weight: 600;
            font-size: 0.875rem;
            color: var(--jld-primary);
            border-bottom: 1px solid var(--jld-border);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .crm-profile-section-title i { opacity: 0.9; }
        .crm-profile-section-body { padding: 1rem 1.25rem; }
        .crm-profile-dl { display: grid; gap: 0.45rem 1rem; margin: 0; font-size: 0.875rem; align-items: start; }
        .crm-profile-dl dt { color: var(--jld-gray); font-weight: 500; grid-column: 1; }
        .crm-profile-dl dd { margin: 0; grid-column: 2; overflow-wrap: anywhere; }
        .crm-profile-dl.two-cols { grid-template-columns: minmax(7.5rem, 10.5rem) minmax(0, 1fr); }
        .crm-section-card .card-header {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 600;
            font-size: 0.9375rem;
        }
        .crm-section-card .card-header i { color: var(--jld-primary); opacity: 0.9; }
        .crm-contact-item, .crm-activity-item {
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--jld-border);
            font-size: 0.875rem;
        }
        .crm-contact-item:last-child, .crm-activity-item:last-child { border-bottom: none; }
        .crm-contact-editor-row {
            border: 1px solid var(--jld-border);
            border-radius: 0.5rem;
            padding: 0.85rem 1rem;
            margin-bottom: 0.75rem;
            background: #fff;
        }
        .crm-competitor-row, .crm-issue-row {
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--jld-border);
            font-size: 0.875rem;
        }
        .crm-competitor-row:last-child, .crm-issue-row:last-child { border-bottom: none; }
        .intel-marker {
            display: inline-block;
            font-size: 0.65rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            padding: 0.15rem 0.4rem;
            border-radius: 0.25rem;
            vertical-align: middle;
        }
        .intel-marker--factual { background: #1b5e20; color: #fff; }
        .intel-marker--reported { background: #fff3e0; color: #e65100; border: 1px dashed #ef6c00; }
        .intel-marker--estimated { background: #eceff1; color: #455a64; border: 1px solid #90a4ae; }
        .visit-log-form .form-control-lg, .visit-log-form .btn-lg { min-height: 3rem; }
        .visit-contact-list { display: flex; flex-direction: column; gap: 0.5rem; }
        .visit-contact-chip {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.85rem 1rem;
            border: 1px solid var(--jld-border);
            border-radius: 0.5rem;
            font-size: 1rem;
            min-height: 3rem;
        }
        .visit-contact-chip input { width: 1.25rem; height: 1.25rem; flex-shrink: 0; }
        .visit-save { position: sticky; bottom: 0.75rem; z-index: 2; box-shadow: 0 4px 12px rgba(0,0,0,0.12); }
        .visit-log-page { max-width: 32rem; }
        .crm-receivable-summary {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem 1.5rem;
            padding: 0.75rem 0;
            margin-bottom: 0.75rem;
            background: var(--jld-light-gray);
            border-radius: 0.5rem;
            padding: 1rem 1.25rem;
        }
        .crm-receivable-summary .item { font-size: 0.875rem; }
        .crm-receivable-summary .item strong { color: var(--jld-primary); margin-right: 0.35rem; }
        .data-as-of-banner, .feed-unverified {
            display: inline-block;
            vertical-align: top;
            max-width: 100%;
            margin: .25rem .5rem .75rem 0;
            font-size: 0.875rem;
            color: var(--jld-dark-gray);
            overflow-wrap: anywhere;
        }
        .data-as-of-banner summary { padding: .35rem .5rem; border-radius: .375rem; font-weight: 500; }
        .data-as-of-banner summary:hover { text-decoration: underline; }
        .data-as-of-banner[open] { display: block; }
        .data-as-of-banner .feed-message { margin: .4rem 0 .15rem; }
        .data-as-of-banner--fresh summary { color: #176238; }
        .data-as-of-banner--late summary { background: #fff4d5; color: #774800; }
        .data-as-of-banner--stale summary { background: #fdecea; color: #a21c1c; }
        .data-as-of-banner[data-state="missing"]:not(.feed-critical) summary { background: #fff4d5; color: #774800; }
        
        /* Select2 customization */
        .select2-container--bootstrap-5 .select2-selection {
            border: 1px solid var(--jld-border);
            border-radius: 0.5rem;
        }
        
        .select2-container--bootstrap-5 .select2-selection--single {
            height: calc(2.25rem + 2px);
        }
        
        .select2-container--bootstrap-5.select2-container--focus .select2-selection {
            border-color: var(--jld-primary);
            box-shadow: 0 0 0 0.2rem rgba(43, 35, 94, 0.25);
        }
        
        /* Status colors */
        .status-pending { color: #ffc107; }
        .status-partial { color: #fd7e14; }
        .status-completed { color: #198754; }
        
        /* Loading and error states */
        .loading {
            display: none;
            text-align: center;
            padding: 2rem;
        }
        
        .error-message {
            display: none;
            margin-top: 1rem;
        }
        
        /* Loading spinner */
        .spinner-border-sm {
            width: 1rem;
            height: 1rem;
        }
        
        /* Clickable cards */
        .clickable-card {
            transition: all 0.2s ease;
            position: relative;
            overflow: hidden;
        }
        
        .clickable-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15) !important;
        }
        
        .border-left-primary {
            border-left: 4px solid var(--jld-primary) !important;
        }
        
        .delivery-schedule-card {
            transition: all 0.2s ease;
        }
        
        .delivery-schedule-card:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .clickable-card:active {
            transform: translateY(0);
        }
        
        .clickable-card::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.1);
            opacity: 0;
            transition: opacity 0.2s ease;
        }
        
        .clickable-card:hover::after {
            opacity: 1;
        }
        
        .mobile-menu-toggle {
            display: none;
        }
        
        .mobile-toggle-fixed {
            display: none;
        }
        
        .user-menu-fixed {
            display: none !important;
        }

        @media (min-width: 992px) {
            .main-content {
                padding: 1.75rem 2rem 2.25rem;
            }
        }
        
        /* Mobile-first optimizations */
        * {
            -webkit-tap-highlight-color: rgba(0, 0, 0, 0.1);
        }
        
        /* Touch-friendly targets */
        .btn, .nav-link, .form-control, .form-select, .card {
            touch-action: manipulation;
        }
        
        /* Better mobile scrolling */
        body {
            -webkit-overflow-scrolling: touch;
            overflow-x: hidden;
        }
        
        /* Responsive adjustments */
        @media (max-width: 991.98px) {
            .main-content {
                padding: .75rem 1rem;
            }
            
            .container-fluid:not(.main-content) {
                padding-left: 0.5rem;
                padding-right: 0.5rem;
            }

            /* Better card spacing on mobile */
            .card {
                margin-bottom: 1rem;
            }
            
            .card-header {
                padding: 1rem;
                font-size: 0.95rem;
            }
            
            /* Better table handling */
            .table-responsive {
                -webkit-overflow-scrolling: touch;
                border-radius: 0.5rem;
                margin-bottom: 0;
            }
            
            .table {
                font-size: 0.875rem;
            }
            
            .table th, .table td {
                padding: 0.75rem 0.5rem;
                white-space: normal;
                vertical-align: top;
            }

            .table th.text-end,
            .table td.text-end {
                white-space: nowrap;
            }

            .nav-pills {
                flex-wrap: nowrap;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
                scrollbar-width: none;
                gap: 0.25rem;
                padding-bottom: 0.25rem;
            }
            .nav-pills::-webkit-scrollbar {
                display: none;
            }
            .nav-pills .nav-link {
                white-space: nowrap;
                flex-shrink: 0;
            }
        }
        
        @media (max-width: 767.98px) {
            .page-header {
                margin-bottom: 1.25rem;
                padding-bottom: 0.75rem;
            }

            .page-header > .d-flex,
            .page-header .d-flex.justify-content-between {
                flex-direction: column;
                align-items: stretch !important;
                gap: 0.75rem;
            }
            
            .page-title {
                font-size: 1.35rem;
                margin-bottom: 0.35rem;
                line-height: 1.3;
            }
            
            .page-subtitle {
                font-size: 0.875rem;
                margin-bottom: 0.5rem;
            }
            
            .page-header .d-flex.flex-wrap.gap-2,
            .page-header .d-flex.gap-2 {
                width: 100%;
            }

            .page-header .d-flex.flex-wrap.gap-2 .btn,
            .page-header .d-flex.gap-2 .btn {
                flex: 1 1 calc(50% - 0.35rem);
                width: auto;
                min-height: 44px;
                font-size: 0.9rem;
                margin-top: 0;
            }

            .page-header .d-flex.flex-wrap.gap-2 .btn:only-child,
            .page-header .d-flex.gap-2 .btn:only-child {
                flex: 1 1 100%;
            }
            
            .card-body {
                padding: 1rem 0.75rem;
            }
            
            .card-header {
                padding: 0.875rem;
                font-size: 0.9rem;
            }
            
            .table-responsive {
                font-size: 0.8rem;
            }
            
            .table th, .table td {
                padding: 0.625rem 0.375rem;
                font-size: 0.8rem;
            }
            
            .btn {
                padding: 0.625rem 1rem;
                font-size: 0.9rem;
                min-height: 44px;
            }
            
            .btn-sm {
                min-height: 36px;
                padding: 0.5rem 0.75rem;
            }
            
            /* Form optimizations */
            .form-control, .form-select {
                font-size: 16px; /* Prevents zoom on iOS */
                padding: 0.75rem;
                min-height: 44px;
            }
            
            .form-label {
                font-size: 0.9rem;
                margin-bottom: 0.5rem;
            }
            
            /* Better spacing */
            .mb-4 {
                margin-bottom: 1.25rem !important;
            }
            
            .mb-3 {
                margin-bottom: 0.875rem !important;
            }
            
            /* Modal optimizations */
            .modal-dialog {
                margin: 0.5rem;
            }

            .modal-fullscreen-sm-down {
                margin: 0;
            }
            
            .modal-content {
                border-radius: 0.5rem;
            }
            
            .modal-header, .modal-body, .modal-footer {
                padding: 1rem;
            }

            .modal-footer {
                flex-wrap: wrap;
                gap: 0.5rem;
            }

            .modal-footer .btn {
                flex: 1 1 auto;
                min-width: calc(50% - 0.25rem);
            }
        }
        
        @media (max-width: 575.98px) {
            .page-title {
                font-size: 1.2rem;
            }
            
            .page-subtitle {
                font-size: 0.8rem;
            }
            
            .card-body {
                padding: 0.75rem 0.5rem;
            }
            
            .card-header {
                padding: 0.75rem;
                font-size: 0.85rem;
            }
            
            .table th, .table td {
                padding: 0.5rem 0.3rem;
                font-size: 0.75rem;
            }
            
            .btn {
                padding: 0.5rem 0.75rem;
                font-size: 0.85rem;
            }
            
            /* Better badge sizing */
            .badge {
                font-size: 0.75rem;
                padding: 0.375rem 0.5rem;
            }

            #summaryCards .col-6 {
                padding-left: 0.35rem;
                padding-right: 0.35rem;
            }
        }
        
        /* Prevent text size adjustment on iOS */
        @media screen and (max-width: 768px) {
            html {
                -webkit-text-size-adjust: 100%;
                text-size-adjust: 100%;
            }
        }
    </style>
    <?php if (isset($user)): ?>
    <link href="/css/workspace.css" rel="stylesheet">
    <?php endif; ?>
</head>
<?php
$isFuelApp = isset($_SERVER['HTTP_USER_AGENT']) && strpos($_SERVER['HTTP_USER_AGENT'], 'JLDFuelApp') !== false;
?>
<body<?= $isFuelApp ? ' class="fuel-app"' : '' ?>>
    <?php if (isset($user)): ?>
    <?php require __DIR__ . '/partials/navigation.php'; ?>
    <?php if (!$isFuelApp): ?><script src="/js/workspace.js"></script><?php endif; ?>
    <main class="main-content container-fluid w-auto" id="omsMain" tabindex="-1">
        <div id="omsError" aria-live="assertive"></div>
        <div id="omsSuccess" aria-live="polite"></div>
        <?= $content ?>
    </main>
    <?php else: ?>
    <!-- Login page layout -->
    <div class="container-fluid h-100">
        <?= $content ?>
    </div>
    <?php endif; ?>

    <!-- Scripts -->
    <script src="/js/vendor/jquery/jquery-3.6.0.min.js"></script>
    <script src="/js/vendor/bootstrap/bootstrap.bundle.min.js"></script>
    <script src="/js/vendor/chartjs/chart.umd.min.js"></script>
    <script src="/js/vendor/select2/select2.min.js"></script>
    <script>
        // Global CSRF token
        const csrfToken = <?= json_encode((string)($csrf_token ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        
        function escapeHtml(value) {
            if (value === null || value === undefined) return '';
            const div = document.createElement('div');
            div.textContent = String(value);
            return div.innerHTML;
        }
        
        // Global API helper functions
        async function apiCall(url, options = {}) {
            const defaultOptions = {
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                }
            };
            
            let response, rawText;
            try {
                response = await fetch(url, { ...defaultOptions, ...options });
                rawText = await response.text();
            } catch (error) {
                if (error.name === 'AbortError') throw error;
                throw new Error('Connection interrupted. Check your network and refresh before resubmitting any changes.');
            }
            let data;
            try {
                data = rawText ? JSON.parse(rawText) : {};
            } catch (e) {
                if (response.status === 401 || response.redirected && new URL(response.url).pathname === '/login') {
                    throw new Error('Your session has expired. Sign in again to continue.');
                }
                throw new Error(`Could not read the server response (HTTP ${response.status}). Refresh to check the latest records before trying again.`);
            }
            
            if (!response.ok) {
                const parts = [];
                if (data.error) parts.push(data.error);
                if (data.message && data.message !== data.error) parts.push(data.message);
                const error = new Error(parts.join(' — ') || 'Request failed');
                error.payload = data;
                error.status = response.status;
                throw error;
            }
            
            return data;
        }
        
        function showError(message, containerId = 'error-container') {
            const container = document.getElementById(containerId) || document.getElementById('omsError');
            if (container) {
                if (!message || String(message).trim() === '') {
                    container.innerHTML = '';
                    container.style.display = 'none';
                    return;
                }
                const safeMessage = escapeHtml(message).replace(/\n/g, '<br>');
                container.innerHTML = `
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        ${safeMessage}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Dismiss error"></button>
                    </div>
                `;
                container.style.display = 'block';
            }
        }
        
        function showSuccess(message, containerId = 'success-container') {
            const container = document.getElementById(containerId) || document.getElementById('omsSuccess');
            if (container) {
                if (!message || String(message).trim() === '') {
                    container.innerHTML = '';
                    container.style.display = 'none';
                    return;
                }
                const safeMessage = escapeHtml(message).replace(/\n/g, '<br>');
                container.innerHTML = `
                    <div class="alert alert-success alert-dismissible fade show" role="status">
                        ${safeMessage}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Dismiss message"></button>
                    </div>
                `;
                container.style.display = 'block';
            }
        }
        
        function omsToday() {
            return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
        }

        function formatDate(dateString) {
            if (!dateString) return '—';
            // Prefer YYYY-MM-DD from API/DB without timezone shift
            const iso = String(dateString).match(/^(\d{4})-(\d{2})-(\d{2})/);
            if (iso) {
                return `${iso[3]}/${iso[2]}/${iso[1]}`;
            }
            // Already Indian DD/MM/YYYY
            const indian = String(dateString).match(/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})/);
            if (indian) {
                const d = indian[1].padStart(2, '0');
                const m = indian[2].padStart(2, '0');
                return `${d}/${m}/${indian[3]}`;
            }
            const date = new Date(dateString);
            if (isNaN(date.getTime())) return '—';
            const dd = String(date.getDate()).padStart(2, '0');
            const mm = String(date.getMonth() + 1).padStart(2, '0');
            const yyyy = date.getFullYear();
            return `${dd}/${mm}/${yyyy}`;
        }

        function formatDateTime(dateString) {
            if (!dateString) return '—';
            const m = String(dateString).match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
            if (m) {
                return `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}`;
            }
            return formatDate(dateString);
        }
        
        function formatStatus(status) {
            const statusMap = {
                'pending': '<span class="badge bg-warning">Pending</span>',
                'partial': '<span class="badge bg-info">Partial</span>',
                'completed': '<span class="badge bg-success">Completed</span>'
            };
            return statusMap[status] || escapeHtml(status);
        }
        
        function formatPriority(priority) {
            const priorityMap = {
                'normal': '<span class="badge bg-secondary">Normal</span>',
                'urgent': '<span class="badge bg-danger">Urgent</span>'
            };
            return priorityMap[priority] || escapeHtml(priority);
        }
        
        async function logout() {
            try {
                await apiCall('/api/logout', { method: 'POST' });
                window.location.href = '/login';
            } catch (error) {
                console.error('Logout failed:', error);
                window.location.href = '/login';
            }
        }

        async function switchCompany(companyId) {
            try {
                await apiCall('/api/companies/active', {
                    method: 'POST',
                    body: JSON.stringify({ company_id: companyId })
                });
                window.location.reload();
            } catch (error) {
                showError(error.message || 'Failed to switch company');
            }
        }
    </script>
    <script src="/js/data-as-of-banner.js?v=2"></script>
    <script src="/js/account-context.js"></script>
    <script src="/js/visit-log.js"></script>
</body>
</html>

