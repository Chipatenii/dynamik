<?php

declare(strict_types=1);

// Messages for the KYC document screens (PHASES.md P1-06). Not in CONTENT.md. Approved by
// Innocent on 14 December 2026. They follow BRAND_UI.md section 4.

return [

    'type_required' => 'Choose which document you are uploading.',
    'file_required' => 'Choose a file to upload.',
    'file_type' => 'Upload a PDF, JPEG or PNG file.',
    'file_size' => 'Upload a file of up to :megabytes MB.',
    'file_unreadable' => 'We could not read this file. Upload a clear PDF, JPEG or PNG file.',
    'image_too_large' => 'This photo is too large. Upload a photo of up to :megapixels megapixels.',
    'duplicate' => 'You already uploaded this file.',
    'type_full' => 'You have uploaded all the files needed here. Remove one to add another.',
    'locked' => 'Your documents cannot be changed at this stage.',

    'uploaded' => 'Your file was uploaded.',
    'submitted' => 'All your documents are uploaded and submitted for review.',
    'removed' => 'Your file was removed.',
    'link_expired' => 'This download link has expired. Choose Download file again.',

];
