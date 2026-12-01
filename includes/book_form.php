<?php

declare(strict_types=1);

/**
 * Shared logic for the admin "Add book" and "Edit book" forms.
 * The matching HTML lives in includes/book_form_fields.php.
 */

function book_form_defaults(): array
{
    return [
        'title' => '',
        'description' => '',
        'category_id' => '',
        'author_ids' => [],
        'new_author' => '',
        'publication_year' => '',
        'isbn' => '',
        'publisher' => '',
        'edition' => '',
        'price' => number_format(BookModel::DEFAULT_PRICE, 2, '.', ''),
        'stock' => (string)BookModel::DEFAULT_STOCK,
    ];
}

/** Builds the form values from an existing book row and its authors (for the edit page). */
function book_form_from_book(array $book, array $authors): array
{
    return [
        'title' => (string)$book['title'],
        'description' => (string)($book['description'] ?? ''),
        'category_id' => $book['category_id'] !== null ? (string)$book['category_id'] : '',
        'author_ids' => array_map(static fn($a) => (int)$a['id'], $authors),
        'new_author' => '',
        'publication_year' => $book['publication_year'] !== null ? (string)$book['publication_year'] : '',
        'isbn' => (string)($book['isbn'] ?? ''),
        'publisher' => (string)($book['publisher'] ?? ''),
        'edition' => (string)($book['edition'] ?? ''),
        'price' => number_format((float)$book['price'], 2, '.', ''),
        'stock' => (string)(int)$book['stock'],
    ];
}

function book_form_from_post(array $post): array
{
    $authorIds = [];
    foreach ((array)($post['author_ids'] ?? []) as $aid) {
        if (ctype_digit((string)$aid) && (int)$aid > 0) {
            $authorIds[] = (int)$aid;
        }
    }

    return [
        'title' => trim((string)($post['title'] ?? '')),
        'description' => trim((string)($post['description'] ?? '')),
        'category_id' => trim((string)($post['category_id'] ?? '')),
        'author_ids' => array_values(array_unique($authorIds)),
        'new_author' => trim((string)($post['new_author'] ?? '')),
        'publication_year' => trim((string)($post['publication_year'] ?? '')),
        'isbn' => trim((string)($post['isbn'] ?? '')),
        'publisher' => trim((string)($post['publisher'] ?? '')),
        'edition' => trim((string)($post['edition'] ?? '')),
        'price' => trim((string)($post['price'] ?? '')),
        'stock' => trim((string)($post['stock'] ?? '')),
    ];
}

/** Returns the first validation problem, or '' when the form is fine. */
function book_form_validate(array $form, BookModel $bookModel, int $editingBookId = 0): string
{
    $priceValid = preg_match('/^\d{1,4}(\.\d{1,2})?$/', $form['price']) === 1
        && (float)$form['price'] >= BookModel::MIN_PRICE
        && (float)$form['price'] <= BookModel::MAX_PRICE;

    if ($form['title'] === '') {
        return 'Book title is required.';
    }
    if (mb_strlen($form['title']) > 255) {
        return 'Book title must be 255 characters or fewer.';
    }
    if (empty($form['author_ids']) && $form['new_author'] === '') {
        return 'Please select at least one author or enter a new author name.';
    }
    if (mb_strlen($form['new_author']) > 255) {
        return 'Author name must be 255 characters or fewer.';
    }
    if ($form['isbn'] !== '' && mb_strlen($form['isbn']) > 20) {
        return 'ISBN must be 20 characters or fewer.';
    }
    if ($form['publisher'] !== '' && mb_strlen($form['publisher']) > 150) {
        return 'Publisher must be 150 characters or fewer.';
    }
    if ($form['edition'] !== '' && mb_strlen($form['edition']) > 50) {
        return 'Edition must be 50 characters or fewer.';
    }
    if ($form['publication_year'] !== '' && (!ctype_digit($form['publication_year']) || (int)$form['publication_year'] < 1450 || (int)$form['publication_year'] > 2100)) {
        return 'Publication year must be a valid year between 1450 and 2100.';
    }
    if (!$priceValid) {
        return 'Price must be a number between 0.01 and 9999 (up to 2 decimal places).';
    }
    if (!ctype_digit($form['stock']) || (int)$form['stock'] > BookModel::MAX_STOCK) {
        return 'Stock must be a whole number between 0 and ' . BookModel::MAX_STOCK . '.';
    }
    if ($form['isbn'] !== '') {
        $taken = $editingBookId > 0
            ? $bookModel->isbnTakenByOther($form['isbn'], $editingBookId)
            : $bookModel->isbnExists($form['isbn']);
        if ($taken) {
            return 'A book with this ISBN already exists.';
        }
    }
    return '';
}

/** The data array BookModel::createBookWithAuthors / updateBookWithAuthors expect. */
function book_form_to_data(array $form): array
{
    return [
        'title' => $form['title'],
        'description' => $form['description'],
        'category_id' => $form['category_id'] !== '' ? (int)$form['category_id'] : null,
        'publication_year' => $form['publication_year'] !== '' ? (int)$form['publication_year'] : null,
        'isbn' => $form['isbn'],
        'publisher' => $form['publisher'],
        'edition' => $form['edition'],
        'price' => (float)$form['price'],
        'stock' => (int)$form['stock'],
    ];
}

/** True when the request includes a cover file the admin picked. */
function book_form_has_cover_upload(): bool
{
    return isset($_FILES['cover_image']) && is_array($_FILES['cover_image'])
        && ($_FILES['cover_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

/** A message that is safe to show the admin for a failed save. */
function book_form_error_message(Throwable $e): string
{
    // Validation and upload problems carry readable messages; anything else stays generic.
    // (mysqli_sql_exception is also a RuntimeException, so rule it out first.)
    if ($e instanceof mysqli_sql_exception) {
        return 'Could not save the book. Please try again.';
    }
    if ($e instanceof InvalidArgumentException || $e instanceof RuntimeException) {
        return $e->getMessage();
    }
    return 'Could not save the book. Please try again.';
}
