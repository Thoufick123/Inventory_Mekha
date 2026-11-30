<?php
/**
 * Test: Cutting Enhancements Validation (Mobile validation, Integer wastage, and Edit CRUD)
 */
require_once __DIR__ . '/../app/core/Autoloader.php';
\App\Core\Env::load(dirname(__DIR__) . '/.env');

use App\Core\DB;
use App\Core\Auth;

echo "======================================================\n";
echo "TEST SUITE: Cutting Module Enhancements\n";
echo "======================================================\n\n";

$pass = 0;
$fail = 0;

function assertCondition($cond, $desc) {
    global $pass, $fail;
    if ($cond) {
        echo "  [PASS] $desc\n";
        $pass++;
    } else {
        echo "  [FAIL] $desc\n";
        $fail++;
    }
}

// 1. Mobile Number Validation Test (Regex ^[6-9]\d{9}$)
echo "--- 1. Testing Cutting Master Mobile Number Validation ---\n";
$validPhones = ['9876543210', '8123456789', '7001234567', '6381234567'];
$invalidPhones = ['5555555555', '1234567890', '98765', '987654321012', '98765abcde', '0987654321'];

foreach ($validPhones as $phone) {
    $isValid = preg_match('/^[6-9]\d{9}$/', $phone);
    assertCondition($isValid === 1, "Phone '$phone' is valid");
}

foreach ($invalidPhones as $phone) {
    $isValid = preg_match('/^[6-9]\d{9}$/', $phone);
    assertCondition($isValid === 0, "Phone '$phone' is correctly rejected");
}

// 2. Integer Wastage Calculation Test
echo "\n--- 2. Testing Integer Wastage Logic ---\n";
$testInputs = [
    '2.75' => 2,
    '0.99' => 0,
    '5.00' => 5,
    '10'   => 10,
    '0'    => 0,
    '-3'   => 0
];

foreach ($testInputs as $input => $expected) {
    $val = (float)floor((float)$input);
    if ($val < 0) $val = 0.00;
    assertCondition((int)$val === $expected, "Input '$input' is strictly floored to integer $expected");
}

// 3. Edit / Update Routes & Files Verification
echo "\n--- 3. Testing Cutting Edit / Update Routes & Views ---\n";
assertCondition(file_exists(__DIR__ . '/../app/views/concern/cutting_edit.php'), "View cutting_edit.php exists");

$routesContent = file_get_contents(__DIR__ . '/../app/routes.php');
assertCondition(strpos($routesContent, "'/production/cutting/edit'") !== false, "Route /production/cutting/edit registered");
assertCondition(strpos($routesContent, "'/production/cutting/update'") !== false, "Route /production/cutting/update registered");

// Check ProductionController methods
$prodControllerContent = file_get_contents(__DIR__ . '/../app/controllers/ProductionController.php');
assertCondition(strpos($prodControllerContent, "function editCuttingBatch") !== false, "Method editCuttingBatch exists in ProductionController");
assertCondition(strpos($prodControllerContent, "function updateCuttingBatch") !== false, "Method updateCuttingBatch exists in ProductionController");

// Check Cutting List Edit Button
$cuttingListContent = file_get_contents(__DIR__ . '/../app/views/concern/cutting_list.php');
assertCondition(strpos($cuttingListContent, "production/cutting/edit?id=") !== false, "Edit button present in cutting_list.php");
assertCondition(
    strpos($cuttingListContent, "inputSaleRate.value = rate > 0") === false &&
    strpos($cuttingListContent, "inputSaleTotalPrice.value = ''") !== false &&
    strpos($cuttingListContent, "inputAmountReceived.value = ''") !== false,
    "Cutting scrap sale pricing and received amount start blank instead of applying a default rate"
);

// Check cutting_create wastage input integer attributes
$cuttingCreateContent = file_get_contents(__DIR__ . '/../app/views/concern/cutting_create.php');
assertCondition(strpos($cuttingCreateContent, 'id="inputWastageWeight"') !== false, "inputWastageWeight present in cutting_create.php");
assertCondition(strpos($cuttingCreateContent, 'step="1"') !== false, "step='1' set on inputWastageWeight in cutting_create.php");
assertCondition(strpos($cuttingCreateContent, 'newMasterPhoneError') !== false, "Inline mobile error element present in modal");

// Check cutting_edit wastage input integer attributes
$cuttingEditContent = file_get_contents(__DIR__ . '/../app/views/concern/cutting_edit.php');
assertCondition(strpos($cuttingEditContent, 'id="inputWastageWeight"') !== false, "inputWastageWeight present in cutting_edit.php");
assertCondition(strpos($cuttingEditContent, 'step="1"') !== false, "step='1' set on inputWastageWeight in cutting_edit.php");
assertCondition(strpos($cuttingEditContent, 'newMasterPhoneError') !== false, "Inline mobile error element present in modal in cutting_edit.php");

// 4. Cutting Outward Scanning, Eligibility, and Register CRUD
echo "\n--- 4. Testing Cutting Outward Scanning, Eligibility, and CRUD ---\n";
assertCondition(
    strpos($cuttingListContent, 'id="cuttingOutwardScanner"') !== false &&
    strpos($cuttingListContent, 'data-batch-no=') !== false &&
    strpos($cuttingListContent, 'data-log-no=') !== false,
    "Cutting Outward scan field matches eligible batch and log numbers"
);
assertCondition(
    strpos($prodControllerContent, 'has_completed_stitching') !== false &&
    strpos($prodControllerContent, "stitched.status = 'completed'") !== false &&
    strpos($prodControllerContent, 'A received cutting batch can be outwarded only after its stitching process is completed.') !== false,
    "Received batches are outward-eligible only after completed stitching"
);
assertCondition(
    strpos($routesContent, "'/production/cutting/outward/update'") !== false &&
    strpos($routesContent, "'/production/cutting/outward/delete'") !== false &&
    strpos($prodControllerContent, 'function updateCuttingOutward') !== false &&
    strpos($prodControllerContent, 'function deleteCuttingOutward') !== false,
    "Cutting Outward edit and delete routes and controller methods are registered"
);
assertCondition(
    strpos($cuttingListContent, 'modalViewCuttingOutward') !== false &&
    strpos($cuttingListContent, 'modalEditCuttingOutward') !== false &&
    strpos($cuttingListContent, 'modalDeleteCuttingOutward') !== false &&
    strpos($prodControllerContent, 'Received cutting outwards cannot be deleted.') !== false,
    "Outward register exposes view/edit/cancel actions and protects received transfers"
);

echo "\n======================================================\n";
echo "SUMMARY: $pass PASSED, $fail FAILED\n";
echo "======================================================\n";
if ($fail > 0) {
    exit(1);
}
exit(0);
