<?php
/**
 * Book form fields shared by admin.php (add) and admin_book_edit.php (edit).
 * Expects: $form (see includes/book_form.php), $authors, $categories.
 * Optional: $currentCover (string|null) to show the existing cover on the edit page.
 */
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<input type="hidden" name="csrf_token" value="<?= $e(csrf_token())?>">

<div class="form-group">
    <label for="title" class="font-weight-bold text-secondary">Book Title <span class="text-danger">*</span></label>
    <input type="text" name="title" id="title" maxlength="255"
        class="form-control bg-light border-0 shadow-sm" required
        value="<?= $e($form['title'])?>">
</div>

<div class="form-row">
    <div class="form-group col-md-6">
        <label for="author_ids" class="font-weight-bold text-secondary">Authors</label>
        <select name="author_ids[]" id="author_ids" multiple size="5" class="custom-select bg-light border-0 shadow-sm"
            aria-describedby="author_ids_help">
            <?php foreach ($authors as $author): ?>
            <option value="<?= (int)$author['id']?>" <?= in_array((int)$author['id'], $form['author_ids'], true) ? 'selected' : ''?>>
                <?= $e($author['full_name'])?>
            </option>
            <?php endforeach; ?>
        </select>
        <small id="author_ids_help" class="form-text text-muted">Hold Ctrl (or Cmd on a Mac) to pick more than one.</small>
    </div>
    <div class="form-group col-md-6">
        <label for="new_author" class="font-weight-bold text-secondary">Or add a new author</label>
        <input type="text" name="new_author" id="new_author" maxlength="255"
            class="form-control bg-light border-0 shadow-sm"
            placeholder="e.g. Sam Newman"
            value="<?= $e($form['new_author'])?>">
        <small class="form-text text-muted">Pick at least one author, or type a new name here.</small>
    </div>
</div>

<div class="form-row">
    <div class="form-group col-md-4">
        <label for="category_id" class="font-weight-bold text-secondary">Category</label>
        <select name="category_id" id="category_id" class="custom-select bg-light border-0 shadow-sm">
            <option value="">-- Uncategorized --</option>
            <?php foreach ($categories as $cat): ?>
            <option value="<?= (int)$cat['id']?>" <?= (string)$cat['id'] === $form['category_id'] ? 'selected' : ''?>>
                <?= $e($cat['name'])?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group col-md-4">
        <label for="price" class="font-weight-bold text-secondary">Price (AUD) <span class="text-danger">*</span></label>
        <div class="input-group shadow-sm">
            <div class="input-group-prepend">
                <span class="input-group-text border-0">$</span>
            </div>
            <input type="number" name="price" id="price" min="0.01" max="9999" step="0.01"
                class="form-control bg-light border-0" required inputmode="decimal"
                value="<?= $e($form['price'])?>">
        </div>
    </div>
    <div class="form-group col-md-4">
        <label for="stock" class="font-weight-bold text-secondary">Copies in stock <span class="text-danger">*</span></label>
        <input type="number" name="stock" id="stock" min="0" max="<?= BookModel::MAX_STOCK?>" step="1"
            class="form-control bg-light border-0 shadow-sm" required inputmode="numeric"
            value="<?= $e($form['stock'])?>">
    </div>
</div>

<div class="form-row">
    <div class="form-group col-md-4">
        <label for="publisher" class="font-weight-bold text-secondary">Publisher</label>
        <input type="text" name="publisher" id="publisher" maxlength="150"
            class="form-control bg-light border-0 shadow-sm" placeholder="e.g. O'Reilly Media"
            value="<?= $e($form['publisher'])?>">
    </div>
    <div class="form-group col-md-2">
        <label for="edition" class="font-weight-bold text-secondary">Edition</label>
        <input type="text" name="edition" id="edition" maxlength="50"
            class="form-control bg-light border-0 shadow-sm" placeholder="e.g. 2nd"
            value="<?= $e($form['edition'])?>">
    </div>
    <div class="form-group col-md-2">
        <label for="publication_year" class="font-weight-bold text-secondary">Year</label>
        <input type="number" name="publication_year" id="publication_year" min="1450" max="2100"
            class="form-control bg-light border-0 shadow-sm" placeholder="e.g. 2024"
            value="<?= $e($form['publication_year'])?>">
    </div>
    <div class="form-group col-md-4">
        <label for="isbn" class="font-weight-bold text-secondary">ISBN</label>
        <input type="text" name="isbn" id="isbn" maxlength="20"
            class="form-control bg-light border-0 shadow-sm" placeholder="e.g. 9781098123456"
            value="<?= $e($form['isbn'])?>">
    </div>
</div>

<div class="form-group">
    <label for="description" class="font-weight-bold text-secondary">Description</label>
    <textarea name="description" id="description" rows="4"
        class="form-control bg-light border-0 shadow-sm"
        placeholder="Brief synopsis of the book..."><?= $e($form['description'])?></textarea>
</div>

<div class="form-group mb-4">
    <label for="cover_image" class="font-weight-bold text-secondary">
        <?= !empty($currentCover) ? 'Replace Cover Image' : 'Book Cover Image'?>
    </label>
    <?php if (!empty($currentCover)): ?>
    <div class="d-flex align-items-center mb-2">
        <img src="<?= $e($currentCover)?>" alt="Current cover" class="rounded shadow-sm mr-3" style="width: 60px; height: 80px; object-fit: cover;">
        <small class="text-muted">Current cover. Leave the file box empty to keep it.</small>
    </div>
    <?php endif; ?>
    <input type="file" name="cover_image" id="cover_image"
        accept="image/jpeg,image/png,image/webp" class="form-control-file">
    <small class="form-text text-muted">Accepted formats: JPG, PNG, or WebP (max 2 MB). Stored in shared upload storage.</small>
</div>
