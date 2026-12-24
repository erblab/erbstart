<?php

// Only what differs from the settings of Livewire itself.

return [

    /*
     * Files being uploaded: a logo, or a saved collection. Only an admin can send any, and none may be bigger than this.
     * They wait in the private folder of the program until the form is saved.
     */
    'temporary_file_upload' => [
        'disk' => 'local',
        'rules' => ['required', 'file', 'max:5120'],
        'directory' => 'uploads',
        'middleware' => ['throttle:30,1', 'can:create,App\Models\Setting'],
        'preview_mimes' => [],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],

];
