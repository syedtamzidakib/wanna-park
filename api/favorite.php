<?php
/** POST toggle a saved car park for the logged-in customer. */
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('customer');
if (!is_post()) {
    json_response(['ok' => false, 'error' => 'POST required'], 405);
}
csrf_verify();
$fid = input_int('facility');
if (!Facility::findPublic($fid)) {
    json_response(['ok' => false, 'error' => 'Car park not found.'], 404);
}
$exists = Database::value('SELECT COUNT(*) FROM favorites WHERE user_id = :u AND facility_id = :f', ['u' => (int) $user['id'], 'f' => $fid]);
if ($exists) {
    Database::query('DELETE FROM favorites WHERE user_id = :u AND facility_id = :f', ['u' => (int) $user['id'], 'f' => $fid]);
} else {
    Database::insert('favorites', ['user_id' => (int) $user['id'], 'facility_id' => $fid, 'created_at' => now_sql()]);
}
json_response(['ok' => true, 'saved' => !$exists]);
