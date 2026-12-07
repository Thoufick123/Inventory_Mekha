<?php
// Shared JS + CSS for selecting hierarchy master size attributes per roll.
?>
<style>
.prog-attr-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.3rem 0.65rem;
    border-radius: 999px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #334155;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    user-select: none;
    transition: all 0.15s ease;
}
.prog-attr-chip:hover {
    border-color: var(--primary);
    background: var(--primary-light);
}
.prog-attr-chip.active {
    background: var(--primary);
    border-color: var(--primary);
    color: #ffffff;
    box-shadow: 0 1px 3px rgba(var(--primary-rgb), 0.25);
}
.prog-attr-chip input[type="checkbox"] {
    accent-color: #ffffff;
    margin: 0;
    cursor: pointer;
}
</style>

<script>
window.ProgramCatalogAttributes = (function() {
    let hierarchyAttributes = [];
    const quickAddUrl = '<?= \App\Core\Controller::url('/api/attributes/quick-add') ?>';

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function init(attributesFromServer) {
        hierarchyAttributes = Array.isArray(attributesFromServer) ? attributesFromServer : [];
    }

    function buildSectionHtml(index) {
        return `
            <div class="mt-2 pt-2 border-top roll-attr-section d-none" data-roll-index="${index}">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                    <span class="small fw-semibold text-dark">
                        <i class="bi bi-tags text-primary"></i> Size Attributes
                    </span>
                    <div class="input-group input-group-sm" style="max-width: 240px;">
                        <input type="text" class="form-control input-new-attr" placeholder="Add size value (e.g. 3XL)">
                        <button type="button" class="btn btn-outline-primary btn-add-attr fw-semibold">
                            <i class="bi bi-plus-lg"></i> Add
                        </button>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 roll-attr-chips"></div>
                <div class="small text-muted mt-1" style="font-size: 0.72rem;">
                    Values come from the hierarchy attribute master. New sizes are saved there.
                </div>
            </div>
        `;
    }

    function getSelectedValues(card) {
        return Array.from(card.querySelectorAll('.prog-attr-checkbox:checked'))
            .map(checkbox => checkbox.value);
    }

    function getHierarchySizeValues(card) {
        const categoryId = card.querySelector('.select-roll-cat, .select-category')?.value || '';
        const subcategoryId = card.querySelector('.select-roll-subcat, .select-subcategory')?.value || '';
        const subSubcategoryId = card.querySelector('.select-roll-subsubcat, .select-subsubcategory')?.value || '';

        if (!categoryId) return [];

        const values = [];
        hierarchyAttributes.forEach(attribute => {
            if (String(attribute.attribute_type || '').trim().toLowerCase() !== 'size') return;

            const attributeCategoryId = String(attribute.category_id || '');
            const attributeSubcategoryId = String(attribute.subcategory_id || '');
            const attributeSubSubcategoryId = String(attribute.sub_sub_category_id || '');

            if (attributeCategoryId && attributeCategoryId !== String(categoryId)) return;
            if (attributeSubcategoryId && attributeSubcategoryId !== String(subcategoryId)) return;
            if (attributeSubSubcategoryId && attributeSubSubcategoryId !== String(subSubcategoryId)) return;
            if (attributeSubSubcategoryId && !attributeSubcategoryId) return;

            String(attribute.attribute_value || '').split(/[,;|]/).forEach(value => {
                const clean = value.trim();
                if (clean && !values.some(existing => existing.toUpperCase() === clean.toUpperCase())) {
                    values.push(clean);
                }
            });
        });

        return values;
    }

    function renderChipsForCard(card, availableValues, selectedList) {
        const index = card.getAttribute('data-index');
        const chipsContainer = card.querySelector('.roll-attr-chips');
        if (!chipsContainer) return;

        const selectedUpper = (selectedList || []).map(s => String(s).trim().toUpperCase());
        let html = '';
        availableValues.forEach(sz => {
            const isChecked = selectedUpper.includes(sz.toUpperCase());
            html += `
                <label class="prog-attr-chip ${isChecked ? 'active' : ''}">
                    <input type="checkbox" name="rolls[${index}][sizes][]" value="${esc(sz)}" class="prog-attr-checkbox" ${isChecked ? 'checked' : ''}>
                    <span>${esc(sz)}</span>
                </label>
            `;
        });
        chipsContainer.innerHTML = html || '<span class="small text-muted">No size attributes are configured for this hierarchy.</span>';
        bindChipToggleEvents(card);
    }

    function bindChipToggleEvents(card) {
        card.querySelectorAll('.prog-attr-checkbox').forEach(cb => {
            cb.onchange = function() {
                const label = this.closest('.prog-attr-chip');
                if (label) {
                    label.classList.toggle('active', this.checked);
                }
            };
        });
    }

    function bindCardEvents(card) {
        card.querySelectorAll('.select-roll-cat, .select-category, .select-roll-subcat, .select-subcategory, .select-roll-subsubcat, .select-subsubcategory').forEach(select => {
            select.addEventListener('change', () => syncForCard(card));
        });

        const section = card.querySelector('.roll-attr-section');
        const input = section?.querySelector('.input-new-attr');
        const button = section?.querySelector('.btn-add-attr');
        if (!input || !button) return;

        function addSizeAttribute() {
            const value = input.value.trim();
            if (!value) {
                input.focus();
                return;
            }

            const existingCheckbox = Array.from(card.querySelectorAll('.prog-attr-checkbox')).find(
                checkbox => checkbox.value.trim().toUpperCase() === value.toUpperCase()
            );
            if (existingCheckbox) {
                existingCheckbox.checked = true;
                existingCheckbox.dispatchEvent(new Event('change'));
                input.value = '';
                return;
            }

            button.disabled = true;
            const formData = new FormData();
            formData.append('attribute_type', 'size');
            formData.append('attribute_name', 'Size');
            formData.append('attribute_value', value);
            formData.append('action_mode', 'style_builder');

            fetch(quickAddUrl, { method: 'POST', body: formData })
                .then(response => response.json())
                .then(result => {
                    if (!result.success || !result.attribute_value) {
                        throw new Error(result.message || 'Unable to add this size.');
                    }

                    const savedValue = String(result.attribute_value).trim();
                    const sharedValueExists = hierarchyAttributes.some(attribute =>
                        String(attribute.attribute_type || '').trim().toLowerCase() === 'size' &&
                        !attribute.category_id && !attribute.subcategory_id && !attribute.sub_sub_category_id &&
                        String(attribute.attribute_value || '').trim().toUpperCase() === savedValue.toUpperCase()
                    );
                    if (!sharedValueExists) {
                        hierarchyAttributes.push({
                            category_id: null,
                            subcategory_id: null,
                            sub_sub_category_id: null,
                            attribute_type: 'size',
                            attribute_value: savedValue
                        });
                    }

                    document.querySelectorAll('.roll-card').forEach(otherCard => {
                        const selectedValues = getSelectedValues(otherCard);
                        if (otherCard === card) selectedValues.push(savedValue);
                        syncForCard(otherCard, selectedValues);
                    });
                    input.value = '';
                })
                .catch(error => {
                    alert(error.message || 'Network error while adding size attribute.');
                })
                .finally(() => {
                    button.disabled = false;
                });
        }

        button.addEventListener('click', addSizeAttribute);
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter') {
                event.preventDefault();
                addSizeAttribute();
            }
        });
    }

    function syncForCard(card, preselectedSizes = null) {
        if (!card) return;
        const section = card.querySelector('.roll-attr-section');
        if (!section) return;

        const categorySelect = card.querySelector('.select-roll-cat, .select-category');
        if (!categorySelect || !categorySelect.value) {
            section.classList.add('d-none');
            const chips = section.querySelector('.roll-attr-chips');
            if (chips) chips.innerHTML = '';
            return;
        }

        section.classList.remove('d-none');
        const selectedValues = Array.isArray(preselectedSizes) ? preselectedSizes : getSelectedValues(card);
        renderChipsForCard(card, getHierarchySizeValues(card), selectedValues);
    }

    return {
        init,
        buildSectionHtml,
        bindCardEvents,
        syncForCard
    };
})();
</script>
