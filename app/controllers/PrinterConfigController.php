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

        $config = StickerPrinterConfigService::getConfig();
        $pageDims = StickerPrinterConfigService::getComputedPageDimensions($config);

        $this->render('system/printer_config', [
            'pageTitle'     => 'Sticker Printer Configuration',
            'currentModule' => 'printer_config',
            'config'        => $config,
            'pageDims'      => $pageDims,
            'basePath'      => $isAdminScope ? '/admin/printer-config' : '/m/printer-config',
        ]);
    }

    public function save(bool $isAdminScope = true): void {
        if ($isAdminScope) {
            ModuleGuard::enforceSuperAdmin();
        } else {
            ModuleGuard::enforce('label_generation', 'view');
        }

        StickerPrinterConfigService::saveConfig($_POST);
        $this->flash('success', 'Global sticker printer configuration saved. All label & QR prints will now use these dimensions and alignment.');
        $this->redirect($isAdminScope ? '/admin/printer-config' : '/m/printer-config');
    }

    public function reset(bool $isAdminScope = true): void {
        if ($isAdminScope) {
            ModuleGuard::enforceSuperAdmin();
        } else {
            ModuleGuard::enforce('label_generation', 'view');
        }

        StickerPrinterConfigService::resetConfig();
        $this->flash('info', 'Sticker printer configuration reset to 40 × 40 mm (2 stickers per horizontal row) defaults.');
        $this->redirect($isAdminScope ? '/admin/printer-config' : '/m/printer-config');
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

    public function concernReset(): void {
        $this->reset(false);
    }

    public function concernTestPrint(): void {
        $this->testPrint(false);
    }
}
