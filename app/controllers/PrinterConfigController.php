<?php
// app/controllers/PrinterConfigController.php - Global Sticker Printer Configuration & Alignment UI

namespace App\Controllers;

use App\Core\Controller;
use App\Core\ModuleGuard;
use App\Services\StickerPrinterConfigService;

class PrinterConfigController extends Controller {
    public function index(bool $isAdminScope = true): void {
        if ($isAdminScope) {
            ModuleGuard::enforceSuperAdmin();
        } else {
            ModuleGuard::enforce('label_generation', 'view');
        }

        $versionsMeta = StickerPrinterConfigService::getVersionsMeta();
        $activeVersion = $versionsMeta['active_version'];
        $editingVersion = isset($_GET['version'])
            ? StickerPrinterConfigService::normalizeVersionKey((string)$_GET['version'])
            : $activeVersion;
        $config = $versionsMeta['versions'][$editingVersion]['config'] ?? StickerPrinterConfigService::getConfig();
        $pageDims = StickerPrinterConfigService::getComputedPageDimensions($config);

        $this->render('system/printer_config', [
            'pageTitle'      => 'Sticker Printer Configuration',
            'currentModule'  => 'printer_config',
            'config'         => $config,
            'pageDims'       => $pageDims,
            'versionsMeta'   => $versionsMeta,
            'activeVersion'  => $activeVersion,
            'editingVersion' => $editingVersion,
            'basePath'       => $isAdminScope ? '/admin/printer-config' : '/m/printer-config',
        ]);
    }

    public function save(bool $isAdminScope = true): void {
        if ($isAdminScope) {
            ModuleGuard::enforceSuperAdmin();
        } else {
            ModuleGuard::enforce('label_generation', 'view');
        }

        $version = StickerPrinterConfigService::normalizeVersionKey($_POST['version'] ?? StickerPrinterConfigService::getActiveVersion());
        $label = trim((string)($_POST['version_label'] ?? ''));
        StickerPrinterConfigService::saveVersion($version, $_POST, $label !== '' ? $label : null);
        $activeNote = $version === StickerPrinterConfigService::getActiveVersion()
            ? ' It is currently active for all label & QR prints.'
            : ' Click "Activate" on it whenever you want to use it.';
        $this->flash('success', strtoupper($version) . ' sticker configuration saved.' . $activeNote);
        $base = $isAdminScope ? '/admin/printer-config' : '/m/printer-config';
        $this->redirect($base . '?version=' . $version);
    }

    public function activate(bool $isAdminScope = true): void {
        if ($isAdminScope) {
            ModuleGuard::enforceSuperAdmin();
        } else {
            ModuleGuard::enforce('label_generation', 'view');
        }

        $version = StickerPrinterConfigService::normalizeVersionKey($_POST['version'] ?? 'v1');
        $activated = StickerPrinterConfigService::activateVersion($version);
        $this->flash('success', 'Activated ' . ($activated['label'] ?? strtoupper($version)) . '. All label & QR prints now use this configuration.');
        $base = $isAdminScope ? '/admin/printer-config' : '/m/printer-config';
        $this->redirect($base . '?version=' . $version);
    }

    public function reset(bool $isAdminScope = true): void {
        if ($isAdminScope) {
            ModuleGuard::enforceSuperAdmin();
        } else {
            ModuleGuard::enforce('label_generation', 'view');
        }

        $version = StickerPrinterConfigService::normalizeVersionKey($_POST['version'] ?? StickerPrinterConfigService::getActiveVersion());
        StickerPrinterConfigService::resetVersion($version);
        $this->flash('info', strtoupper($version) . ' sticker configuration reset to 40 × 40 mm (2-Up) defaults.');
        $base = $isAdminScope ? '/admin/printer-config' : '/m/printer-config';
        $this->redirect($base . '?version=' . $version);
    }

    public function addVersion(bool $isAdminScope = true): void {
        if ($isAdminScope) {
            ModuleGuard::enforceSuperAdmin();
        } else {
            ModuleGuard::enforce('label_generation', 'view');
        }

        $label = trim((string)($_POST['version_label'] ?? ''));
        $created = StickerPrinterConfigService::addVersion($label !== '' ? $label : null);
        $this->flash('success', 'Added ' . $created['label'] . '. Configure its dimensions below and click Save or Activate.');
        $base = $isAdminScope ? '/admin/printer-config' : '/m/printer-config';
        $this->redirect($base . '?version=' . $created['version']);
    }

    public function deleteVersion(bool $isAdminScope = true): void {
        if ($isAdminScope) {
            ModuleGuard::enforceSuperAdmin();
        } else {
            ModuleGuard::enforce('label_generation', 'view');
        }

        $version = StickerPrinterConfigService::normalizeVersionKey($_POST['version'] ?? '');
        try {
            StickerPrinterConfigService::deleteVersion($version);
            $this->flash('success', strtoupper($version) . ' removed.');
        } catch (\Throwable $e) {
            $this->flash('error', $e->getMessage());
        }
        $base = $isAdminScope ? '/admin/printer-config' : '/m/printer-config';
        $this->redirect($base);
    }

    public function testPrint(bool $isAdminScope = true): void {
        if ($isAdminScope) {
            ModuleGuard::enforceSuperAdmin();
        } else {
            ModuleGuard::enforce('label_generation', 'view');
        }

        $config = StickerPrinterConfigService::getConfig();
        $pageDims = StickerPrinterConfigService::getComputedPageDimensions($config);

        require dirname(__DIR__) . '/views/system/printer_test_sheet.php';
        exit;
    }

    public function concernIndex(): void {
        $this->index(false);
    }

    public function concernSave(): void {
        $this->save(false);
    }

    public function concernActivate(): void {
        $this->activate(false);
    }

    public function concernReset(): void {
        $this->reset(false);
    }

    public function concernAddVersion(): void {
        $this->addVersion(false);
    }

    public function concernDeleteVersion(): void {
        $this->deleteVersion(false);
    }

    public function concernTestPrint(): void {
        $this->testPrint(false);
    }
}
