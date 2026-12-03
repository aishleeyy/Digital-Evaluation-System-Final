$latest = DB::table('event_data_archives')
    ->whereNotNull('batch_id')
    ->whereNotNull('restored_at')
    ->orderByDesc('restored_at')
    ->value('batch_id');

echo "Latest: " . ($latest ?: 'None') . PHP_EOL;

if ($latest) {
    DB::table('event_data_archives')
        ->where('batch_id', '!=', $latest)
        ->whereNotNull('restored_at')
        ->update(['restored_at' => null, 'restored_by' => null]);
    echo "Updated older restored batches." . PHP_EOL;
}
