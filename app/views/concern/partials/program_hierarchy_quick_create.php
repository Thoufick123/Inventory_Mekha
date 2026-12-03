<?php
$hierarchyConcernId = (int)($selectedCid ?? 0);
$hierarchyConcerns = $allConcerns ?? [];
?>
<div class="modal fade" id="programHierarchyCreateModal" tabindex="-1" aria-labelledby="programHierarchyCreateTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form id="programHierarchyCreateForm" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="tier" id="programHierarchyTier">
                <input type="hidden" name="concern_id" id="programHierarchyConcernId">
                <input type="hidden" name="category_id" id="programHierarchyCategoryId">
                <input type="hidden" name="subcategory_id" id="programHierarchySubcategoryId">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="programHierarchyCreateTitle">Create Category</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger py-2 small d-none" id="programHierarchyCreateError" role="alert"></div>
                    <div id="programHierarchyParentFields" class="d-none">
                        <div class="mb-3 d-none" id="programHierarchyParentCategoryGroup">
                            <label for="programHierarchyParentCategory" class="form-label">Main Category <span class="text-danger">*</span></label>
                            <select id="programHierarchyParentCategory" class="form-select" disabled></select>
                        </div>
                        <div class="mb-3 d-none" id="programHierarchyParentSubcategoryGroup">
                            <label for="programHierarchyParentSubcategory" class="form-label">Subcategory <span class="text-danger">*</span></label>
                            <select id="programHierarchyParentSubcategory" class="form-select" disabled></select>
                        </div>
                    </div>

                    <div class="mb-3 d-none" id="programHierarchyConcernGroup">
                        <label for="programHierarchyConcernSelect" class="form-label">Concern <span class="text-danger">*</span></label>
                        <select id="programHierarchyConcernSelect" class="form-select">
                            <option value="">Select Concern</option>
                            <?php foreach ($hierarchyConcerns as $concern): ?>
                                <option value="<?= (int)$concern['id'] ?>"><?= htmlspecialchars($concern['name'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="programHierarchyName" class="form-label"><span id="programHierarchyNameLabel">Category Name</span> <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="programHierarchyName" class="form-control" maxlength="100" required>
                    </div>
                    <div class="mb-3">
                        <label for="programHierarchyCode" class="form-label">Short Code</label>
                        <input type="text" name="code" id="programHierarchyCode" class="form-control text-uppercase" maxlength="10">
                    </div>

                    <div id="programHierarchyCategoryDefaults" class="d-none">
                        <div class="mb-3">
                            <label for="programHierarchyDefaultHsn" class="form-label">Default HSN</label>
                            <input type="text" name="default_hsn" id="programHierarchyDefaultHsn" class="form-control font-monospace" placeholder="Search HSN" inputmode="numeric" pattern="\d{4}(\d{2}){0,2}" maxlength="8" data-hsn-autocomplete data-hsn-type="HSN" data-hsn-gst-target="#programHierarchyDefaultGst" autocomplete="off">
                        </div>
                        <div class="mb-0">
                            <label for="programHierarchyDefaultGst" class="form-label">Default GST Rate (%)</label>
                            <input type="number" name="default_gst_rate" id="programHierarchyDefaultGst" class="form-control" min="0" max="100" step="0.01">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="programHierarchyCreateSubmit">
                        <i class="bi bi-plus-lg me-1"></i> Create and Select
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
window.ProgramHierarchyQuickCreate = (function () {
    const config = {
        endpoint: <?= json_encode(\App\Core\Controller::url($programHierarchyEndpoint ?? '/api/programs/hierarchy/create')) ?>,
        concernId: <?= $hierarchyConcernId ?>,
        superAdmin: <?= \App\Core\Auth::isSuperAdmin() ? 'true' : 'false' ?>,
        categories: <?= json_encode($categories ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]' ?>,
        rolls: <?= json_encode($availableRolls ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]' ?>
    };
    const modalElement = document.getElementById('programHierarchyCreateModal');
    const form = document.getElementById('programHierarchyCreateForm');
    const errorElement = document.getElementById('programHierarchyCreateError');
    const titleElement = document.getElementById('programHierarchyCreateTitle');
    const nameLabel = document.getElementById('programHierarchyNameLabel');
    const parentFields = document.getElementById('programHierarchyParentFields');
    const parentCategoryGroup = document.getElementById('programHierarchyParentCategoryGroup');
    const parentSubcategoryGroup = document.getElementById('programHierarchyParentSubcategoryGroup');
    const parentCategorySelect = document.getElementById('programHierarchyParentCategory');
    const parentSubcategorySelect = document.getElementById('programHierarchyParentSubcategory');
    const concernGroup = document.getElementById('programHierarchyConcernGroup');
    const concernSelect = document.getElementById('programHierarchyConcernSelect');
    const concernInput = document.getElementById('programHierarchyConcernId');
    const categorySelectors = ['.select-roll-cat', '.select-category'];
    const subcategorySelectors = ['.select-roll-subcat', '.select-subcategory'];
    const subsubcategorySelectors = ['.select-roll-subsubcat', '.select-subsubcategory'];
    let activeCard = null;
    let activeTier = '';
    let modal = null;

    function getModal() {
        if (!modal) modal = bootstrap.Modal.getInstance(modalElement) || new bootstrap.Modal(modalElement);
        return modal;
    }

    function selectedFrom(card, selectors) {
        for (const selector of selectors) {
            const element = card.querySelector(selector);
            if (element) return element;
        }
        return null;
    }

    function syncCard(card) {
        const category = selectedFrom(card, categorySelectors);
        const subcategory = selectedFrom(card, subcategorySelectors);
        const subcategoryButton = card.querySelector('[data-tier="subcategory"]');
        const subsubcategoryButton = card.querySelector('[data-tier="subsubcategory"]');
        if (subcategoryButton) subcategoryButton.disabled = !category || !category.value;
        if (subsubcategoryButton) subsubcategoryButton.disabled = !subcategory || !subcategory.value;
    }

    function open(button) {
        const card = button.closest('.roll-card');
        const tier = button.dataset.tier;
        if (!card || !['category', 'subcategory', 'subsubcategory'].includes(tier)) return;

        const categorySelect = selectedFrom(card, categorySelectors);
        const subcategorySelect = selectedFrom(card, subcategorySelectors);
        if (tier !== 'category' && (!categorySelect || !categorySelect.value)) return;
        if (tier === 'subsubcategory' && (!subcategorySelect || !subcategorySelect.value)) return;

        activeCard = card;
        activeTier = tier;
        form.reset();
        errorElement.textContent = '';
        errorElement.classList.add('d-none');
        document.getElementById('programHierarchyTier').value = tier;
        document.getElementById('programHierarchyCategoryId').value = categorySelect ? categorySelect.value : '';
        document.getElementById('programHierarchySubcategoryId').value = tier === 'subsubcategory' && subcategorySelect ? subcategorySelect.value : '';
        parentFields.classList.toggle('d-none', tier === 'category');
        parentCategoryGroup.classList.toggle('d-none', tier === 'category');
        parentSubcategoryGroup.classList.toggle('d-none', tier !== 'subsubcategory');
        parentCategorySelect.replaceChildren();
        parentSubcategorySelect.replaceChildren();

        const category = categorySelect
            ? config.categories.find(item => String(item.id) === String(categorySelect.value))
            : null;
        const rollSelect = card.querySelector('.select-roll-item');
        const roll = rollSelect
            ? config.rolls.find(item => String(item.id) === String(rollSelect.value))
            : null;
        const rollConcernId = roll ? Number(roll.concern_id || 0) : 0;
        const categoryConcernId = category ? Number(category.concern_id || 0) : 0;
        let targetConcernId = config.concernId;
        if (tier === 'category' && !targetConcernId) targetConcernId = rollConcernId;
        if (tier !== 'category') targetConcernId = categoryConcernId || config.concernId;

        const needsConcernChoice = config.superAdmin && tier === 'category' && !targetConcernId;
        concernGroup.classList.toggle('d-none', !needsConcernChoice);
        concernSelect.required = needsConcernChoice;
        concernSelect.value = '';
        concernInput.value = targetConcernId || '';

        if (tier !== 'category') {
            parentCategorySelect.add(new Option(categorySelect.selectedOptions[0].textContent, categorySelect.value, true, true));
        }
        if (tier === 'subsubcategory') {
            parentSubcategorySelect.add(new Option(subcategorySelect.selectedOptions[0].textContent, subcategorySelect.value, true, true));
        }

        if (tier === 'category') {
            titleElement.textContent = 'Create Main Category';
            nameLabel.textContent = 'Category Name';
        } else if (tier === 'subcategory') {
            titleElement.textContent = 'Create Subcategory';
            nameLabel.textContent = 'Subcategory Name';
        } else {
            titleElement.textContent = 'Create Sub-subcategory';
            nameLabel.textContent = 'Sub-subcategory Name';
        }
        document.getElementById('programHierarchyCategoryDefaults').classList.toggle('d-none', tier !== 'category');
        getModal().show();
        document.getElementById('programHierarchyName').focus();
    }

    document.addEventListener('click', event => {
        const button = event.target.closest('.btn-program-create-hierarchy');
        if (button) open(button);
    });
    document.addEventListener('change', event => {
        const card = event.target.closest('.roll-card');
        if (card && (categorySelectors.concat(subcategorySelectors).some(selector => event.target.matches(selector)))) {
            syncCard(card);
        }
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!form.reportValidity()) return;

        const submitButton = document.getElementById('programHierarchyCreateSubmit');
        if (concernSelect.required) {
            concernInput.value = concernSelect.value;
        }
        if (!concernInput.value) {
            errorElement.textContent = 'Choose a concern before creating this category.';
            errorElement.classList.remove('d-none');
            return;
        }

        submitButton.disabled = true;
        errorElement.textContent = '';
        errorElement.classList.add('d-none');
        try {
            let response;
            try {
                response = await fetch(config.endpoint, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                });
            } catch (error) {
                errorElement.textContent = 'Unable to reach the server. Check your connection and try again.';
                errorElement.classList.remove('d-none');
                return;
            }

            let result;
            try {
                result = await response.json();
            } catch (error) {
                errorElement.textContent = 'The server returned an invalid response. Please try again.';
                errorElement.classList.remove('d-none');
                return;
            }
            if (!response.ok || !result.success) {
                errorElement.textContent = result.message || 'Unable to create this category.';
                errorElement.classList.remove('d-none');
                return;
            }

            if (result.tier === 'category' && !config.categories.some(item => String(item.id) === String(result.id))) {
                config.categories.push(result);
            }
            if (typeof window.programHierarchyCreated !== 'function') {
                errorElement.textContent = 'The category was created, but the Program form could not select it. Refresh and verify the saved category.';
                errorElement.classList.remove('d-none');
                return;
            }
            try {
                await window.programHierarchyCreated(result, activeCard, activeTier);
            } catch (error) {
                errorElement.textContent = 'The category was created, but the Program form could not select it. Refresh and verify the saved category.';
                errorElement.classList.remove('d-none');
                return;
            }
            getModal().hide();
        } finally {
            submitButton.disabled = false;
        }
    });

    return { open, syncCard };
})();
</script>
