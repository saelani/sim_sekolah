<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->darkMode(false)
            ->maxContentWidth(Width::Full)
            ->font('Inter')
            ->colors([
                'primary' => Color::hex('#2b70af'),
                'info'    => Color::hex('#3892d3'),
                'success' => Color::hex('#7cb342'),
                'warning' => Color::hex('#f59e0b'),
                'danger'  => Color::hex('#d9534f'),
                'gray'    => Color::Slate,
            ])
            ->brandName('Aplikasi Dapodik · SIM Sekolah')
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): HtmlString => new HtmlString(<<<'HTML'
                    <style>
                        /* ================= GLOBAL & LOCK LIGHT THEME ================= */
                        html, body.fi-body, .fi-layout, .fi-main {
                            background-color: #f0f2f5 !important;
                            color: #333333 !important;
                            font-size: 14.5px !important;
                        }

                        /* ================= FULL WIDTH CONTENT ================= */
                        .fi-main,
                        .fi-main > div,
                        .fi-page,
                        .fi-page > div,
                        .fi-section,
                        .fi-section-content-ctn,
                        .fi-ta-ctn,
                        .fi-ta-content {
                            max-width: 100% !important;
                            width: 100% !important;
                        }

                        .fi-main {
                            padding-left: 14px !important;
                            padding-right: 14px !important;
                            padding-top: 12px !important;
                            padding-bottom: 14px !important;
                        }

                        /* ================= TOPBAR BIRU KHAS DAPODIK ================= */
                        .fi-topbar,
                        .fi-topbar > div,
                        .fi-topbar nav {
                            background-color: #2b70af !important;
                            background-image: linear-gradient(180deg, #327bc0 0%, #26659e 100%) !important;
                            border-bottom: 1px solid #1e5282 !important;
                            box-shadow: none !important;
                            height: 48px !important;
                            min-height: 48px !important;
                        }

                        .fi-topbar *,
                        .fi-topbar button,
                        .fi-topbar a,
                        .fi-topbar span,
                        .fi-topbar svg {
                            color: #ffffff !important;
                        }

                        .fi-topbar button:hover,
                        .fi-topbar a:hover {
                            background-color: rgba(255, 255, 255, 0.14) !important;
                        }

                        /* Dropdown profil di topbar */
                        .fi-dropdown-panel {
                            background-color: #ffffff !important;
                            border: 1px solid #cfd4da !important;
                            border-radius: 3px !important;
                        }

                        .fi-dropdown-panel *,
                        .fi-dropdown-list-item,
                        .fi-dropdown-list-item span,
                        .fi-dropdown-list-item svg {
                            color: #333333 !important;
                            font-size: 13.5px !important;
                        }

                        .fi-dropdown-list-item:hover {
                            background-color: #e9ecef !important;
                        }

                        /* ================= SIDEBAR ABU-ABU GELAP DAPODIK ================= */
                        .fi-sidebar {
                            background-color: #373d43 !important;
                            background-image: none !important;
                            border-right: 1px solid #2b3035 !important;
                        }

                        .fi-sidebar-header {
                            background-color: #2d3238 !important;
                            border-bottom: 1px solid #23272c !important;
                            height: 48px !important;
                            min-height: 48px !important;
                        }

                        .fi-sidebar .fi-logo {
                            color: #ffffff !important;
                            font-weight: 700 !important;
                            font-size: 15.5px !important;
                        }

                        .fi-sidebar .fi-sidebar-group-label,
                        .fi-sidebar .fi-sidebar-group-collapse-button {
                            color: #adb5bd !important;
                            font-size: 13px !important;
                            text-transform: none !important;
                            letter-spacing: 0 !important;
                        }

                        /* Item sidebar default */
                        .fi-sidebar .fi-sidebar-item-button,
                        .fi-sidebar .fi-sidebar-item > a,
                        .fi-sidebar .fi-sidebar-item > button {
                            background-color: transparent !important;
                            border-radius: 2px !important;
                            padding-top: 7px !important;
                            padding-bottom: 7px !important;
                        }

                        .fi-sidebar .fi-sidebar-item-label,
                        .fi-sidebar .fi-sidebar-item-icon,
                        .fi-sidebar .fi-sidebar-item-button span,
                        .fi-sidebar .fi-sidebar-item-button svg,
                        .fi-sidebar .fi-sidebar-item > a span,
                        .fi-sidebar .fi-sidebar-item > a svg {
                            color: #c8cdd3 !important;
                            font-size: 14px !important;
                            font-weight: 400 !important;
                        }

                        /* Hover & Focus di sidebar */
                        .fi-sidebar .fi-sidebar-item:not(.fi-sidebar-item-active) .fi-sidebar-item-button:hover,
                        .fi-sidebar .fi-sidebar-item:not(.fi-sidebar-item-active) .fi-sidebar-item-button:focus,
                        .fi-sidebar .fi-sidebar-item:not(.fi-sidebar-item-active) > a:hover,
                        .fi-sidebar .fi-sidebar-item:not(.fi-sidebar-item-active) > button:hover {
                            background-color: #2f343a !important;
                        }

                        .fi-sidebar .fi-sidebar-item:not(.fi-sidebar-item-active) .fi-sidebar-item-button:hover *,
                        .fi-sidebar .fi-sidebar-item:not(.fi-sidebar-item-active) > a:hover * {
                            color: #ffffff !important;
                        }

                        /* Item aktif di sidebar */
                        .fi-sidebar .fi-sidebar-item-active .fi-sidebar-item-button,
                        .fi-sidebar .fi-sidebar-item-active > a,
                        .fi-sidebar .fi-sidebar-item-active > button,
                        .fi-sidebar .fi-sidebar-item-button[aria-current="page"],
                        .fi-sidebar a[aria-current="page"] {
                            background-color: #25292e !important;
                            border-left: 3px solid #3892d3 !important;
                            border-radius: 0 !important;
                        }

                        .fi-sidebar .fi-sidebar-item-active .fi-sidebar-item-button *,
                        .fi-sidebar .fi-sidebar-item-active > a *,
                        .fi-sidebar .fi-sidebar-item-button[aria-current="page"] *,
                        .fi-sidebar a[aria-current="page"] * {
                            color: #ffffff !important;
                            font-weight: 600 !important;
                        }

                        /* ================= HEADER HALAMAN & TOMBOL EXTJS STYLE ================= */
                        .fi-header-heading {
                            color: #2b70af !important;
                            font-size: 21px !important;
                            font-weight: 700 !important;
                        }

                        .fi-btn {
                            border-radius: 3px !important;
                            box-shadow: none !important;
                            font-size: 13.5px !important;
                            font-weight: 500 !important;
                        }

                        /* ================= FORM INPUT BORDER TEGAS (DAPODIK STYLE) ================= */
                        .fi-fo-field-wrp-label label {
                            color: #1e293b !important;
                            font-weight: 600 !important;
                            font-size: 13.5px !important;
                        }

                        .fi-input-wrp,
                        .fi-select-input,
                        .fi-fo-textarea textarea {
                            background-color: #ffffff !important;
                            border: 1px solid #94a3b8 !important;
                            border-radius: 3px !important;
                            box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.05) !important;
                            --tw-ring-color: transparent !important;
                            --tw-ring-shadow: none !important;
                        }

                        .fi-input-wrp input,
                        .fi-input-wrp select,
                        .fi-input-wrp textarea,
                        .fi-fo-field-wrp input[type="text"],
                        .fi-fo-field-wrp input[type="number"],
                        .fi-fo-field-wrp input[type="email"],
                        .fi-fo-field-wrp input[type="password"],
                        .fi-fo-field-wrp input[type="date"],
                        .fi-fo-field-wrp input[type="datetime-local"],
                        .fi-fo-field-wrp select,
                        .fi-fo-field-wrp textarea {
                            background-color: #ffffff !important;
                            color: #0f172a !important;
                            font-size: 13.5px !important;
                            border: none !important;
                            box-shadow: none !important;
                        }

                        .fi-fo-field-wrp textarea,
                        .fi-fo-field-wrp select {
                            border: 1px solid #94a3b8 !important;
                            border-radius: 3px !important;
                        }

                        .fi-input-wrp:hover,
                        .fi-select-input:hover,
                        .fi-fo-field-wrp textarea:hover,
                        .fi-fo-field-wrp select:hover {
                            border-color: #64748b !important;
                        }

                        .fi-input-wrp:focus-within,
                        .fi-select-input:focus-within,
                        .fi-fo-field-wrp input:focus,
                        .fi-fo-field-wrp select:focus,
                        .fi-fo-field-wrp textarea:focus {
                            border-color: #2b70af !important;
                            outline: none !important;
                            box-shadow: 0 0 0 2px rgba(43, 112, 175, 0.2) !important;
                        }

                        /* ================= TABEL & PANEL GRID KHAS DAPODIK ================= */
                        .fi-section,
                        .fi-ta-ctn,
                        .fi-wi-stats-overview-stat {
                            background-color: #ffffff !important;
                            border: 1px solid #cfd4da !important;
                            border-radius: 3px !important;
                            box-shadow: none !important;
                        }

                        /* Header kolom tabel termasuk kolom Action */
                        .fi-ta-header-cell,
                        th.fi-ta-actions-header-cell,
                        .fi-ta-table thead tr th {
                            background-color: #f1f3f5 !important;
                            background-image: linear-gradient(180deg, #ffffff 0%, #e9ecef 100%) !important;
                            color: #495057 !important;
                            font-weight: 600 !important;
                            font-size: 13.5px !important;
                            border-bottom: 1px solid #ced4da !important;
                            border-right: 1px solid #dee2e6 !important;
                            padding-top: 9px !important;
                            padding-bottom: 9px !important;
                        }

                        /* Tampilkan judul "Aksi" pada header kolom Action */
                        th.fi-ta-actions-header-cell .sr-only,
                        .fi-ta-table thead tr th:last-child .sr-only {
                            position: static !important;
                            width: auto !important;
                            height: auto !important;
                            margin: 0 !important;
                            overflow: visible !important;
                            clip: auto !important;
                            white-space: nowrap !important;
                            color: #495057 !important;
                            font-weight: 600 !important;
                            font-size: 13.5px !important;
                        }

                        th.fi-ta-actions-header-cell:not(:has(.sr-only))::after,
                        .fi-ta-table thead tr th:last-child:not(:has(.sr-only))::after {
                            content: "Aksi";
                            color: #495057;
                            font-weight: 600;
                            font-size: 13.5px;
                        }

                        /* Sel dan baris tabel padat dengan zebra striping */
                        .fi-ta-table tbody tr {
                            background-color: #ffffff !important;
                            border-bottom: 1px solid #e9ecef !important;
                        }

                        .fi-ta-table tbody tr:nth-child(even) {
                            background-color: #f8f9fa !important;
                        }

                        .fi-ta-table tbody tr:hover {
                            background-color: #e8f2fc !important;
                        }

                        .fi-ta-cell {
                            border-right: 1px solid #f1f3f5 !important;
                            padding-top: 7px !important;
                            padding-bottom: 7px !important;
                            font-size: 13.5px !important;
                            color: #333333 !important;
                        }
                    </style>
                HTML)
            )
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\Filament\Admin\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\Filament\Admin\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}