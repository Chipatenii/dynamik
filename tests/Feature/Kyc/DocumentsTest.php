<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycDocumentType;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Models\KycDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

// PHASES.md P1-06, CLAUDE.md section 10 rule 5, SECURITY.md items 5, 6, 7 and 9.

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('local');
});

function kycBorrower(KycStatus $status = KycStatus::NotSubmitted): User
{
    return User::factory()->has(Borrower::factory()->state(['kyc_status' => $status]))->create();
}

// A real upload, so its type is read from the content as in production. Laravel's fake
// files report a type from their name instead.
function realUpload(string $name, string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'kyc-test-');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, null, UPLOAD_ERR_OK, true);
}

function pdfUpload(string $name = 'document.pdf', string $marker = 'one'): UploadedFile
{
    return realUpload($name, "%PDF-1.4\n% {$marker}\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
}

function jpegBytes(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, (int) imagecolorallocate($image, 0, 136, 90));
    ob_start();
    imagejpeg($image);

    return (string) ob_get_clean();
}

// A JPEG with an EXIF orientation tag, as phone cameras write it.
function jpegWithOrientation(int $width, int $height, int $orientation): string
{
    $jpeg = jpegBytes($width, $height);
    $tiff = "II*\x00".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0);
    $exif = "Exif\x00\x00".$tiff;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
}

// A PNG header that claims a huge picture, with no picture data behind it.
function pngClaiming(int $width, int $height): string
{
    $header = 'IHDR'.pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
    $chunk = pack('N', 13).$header.pack('N', crc32($header));
    $end = pack('N', 0).'IEND'.pack('N', crc32('IEND'));

    return "\x89PNG\r\n\x1a\n".$chunk.$end;
}

function storedBytes(KycDocument $document): string
{
    return (string) Storage::disk('local')->get($document->path);
}

function uploadAs(User $user, KycDocumentType $type, UploadedFile $file): TestResponse
{
    return test()->actingAs($user, 'borrower')
        ->from('/app/documents')
        ->post('/app/documents', ['type' => $type->value, 'file' => $file]);
}

it('sends guests to the login page', function (): void {
    $this->get('/app/documents')->assertRedirect('/app/login');
    $this->post('/app/documents')->assertRedirect('/app/login');
});

it('shows the borrower the documents they still need', function (): void {
    $user = kycBorrower();

    $this->actingAs($user, 'borrower')
        ->get('/app/documents')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('borrower/documents')
            ->where('kycStatus', 'not_submitted')
            ->where('canChange', true)
            ->where('maxFileMegabytes', 10)
            ->has('types', 4)
            ->where('types.1.type', 'payslip')
            ->where('types.1.max', 3)
            ->where('types.1.complete', false)
            ->where('types.1.canUpload', true)
            ->where('types.1.documents', []));
});

it('stores a PDF on the private disk under a random name', function (): void {
    $user = kycBorrower();

    uploadAs($user, KycDocumentType::Nrc, pdfUpload('my-nrc-000123.pdf'))
        ->assertRedirect('/app/documents')
        ->assertSessionHas('status', 'Your file was uploaded.');

    $document = KycDocument::query()->sole();

    expect($document->path)->toMatch('#^kyc/[0-9a-f]{40}\.pdf$#')
        ->and($document->path)->not->toContain('my-nrc')
        ->and($document->mime_type)->toBe('application/pdf')
        ->and($document->review_status)->toBe(DocumentReviewStatus::Pending)
        ->and($document->sha256)->toBe(hash('sha256', storedBytes($document)));

    Storage::disk('local')->assertExists($document->path);
});

it('writes photos out again, which drops anything hidden in them', function (): void {
    $user = kycBorrower();
    $original = jpegBytes(400, 300)."<?php echo 'hidden'; ?>";

    uploadAs($user, KycDocumentType::Nrc, realUpload('photo.jpg', $original))
        ->assertSessionHasNoErrors();

    $stored = storedBytes(KycDocument::query()->sole());

    expect($stored)->not->toBe($original)
        ->and($stored)->not->toContain('<?php')
        ->and(getimagesizefromstring($stored))->toMatchArray([0 => 400, 1 => 300, 'mime' => 'image/jpeg']);
});

it('turns phone photos the right way up and removes the camera data', function (): void {
    $user = kycBorrower();

    uploadAs($user, KycDocumentType::Nrc, realUpload('photo.jpg', jpegWithOrientation(40, 20, 6)))
        ->assertSessionHasNoErrors();

    $stored = storedBytes(KycDocument::query()->sole());
    $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($stored));

    expect(getimagesizefromstring($stored))->toMatchArray([0 => 20, 1 => 40])
        ->and(is_array($exif) ? ($exif['Orientation'] ?? null) : null)->toBeNull();
});

it('shrinks very large photos to 2500 pixels on the longest side', function (): void {
    $user = kycBorrower();

    uploadAs($user, KycDocumentType::Nrc, realUpload('photo.jpg', jpegBytes(3000, 1000)))
        ->assertSessionHasNoErrors();

    expect(getimagesizefromstring(storedBytes(KycDocument::query()->sole())))->toMatchArray([0 => 2500, 1 => 833]);
});

it('keeps PNG files as PNG', function (): void {
    $user = kycBorrower();
    $image = imagecreatetruecolor(50, 50);
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    uploadAs($user, KycDocumentType::Nrc, realUpload('scan.png', $png))->assertSessionHasNoErrors();

    $document = KycDocument::query()->sole();

    expect($document->mime_type)->toBe('image/png')
        ->and($document->path)->toEndWith('.png');
});

it('refuses files that are not a PDF, JPEG or PNG, whatever their name says', function (UploadedFile $file): void {
    $user = kycBorrower();

    uploadAs($user, KycDocumentType::Nrc, $file)
        ->assertSessionHasErrors(['file' => 'Upload a PDF, JPEG or PNG file.']);

    expect(KycDocument::query()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty('kyc');
})->with([
    'a program renamed to .pdf' => fn () => realUpload('nrc.pdf', "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF\x00\x00".str_repeat("\x00", 64)),
    'a web page renamed to .jpg' => fn () => realUpload('nrc.jpg', '<html><script>alert(1)</script></html>'),
    'a text file' => fn () => realUpload('nrc.txt', 'not a document'),
]);

it('refuses a file over 10 MB', function (): void {
    $user = kycBorrower();

    uploadAs($user, KycDocumentType::Nrc, UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf'))
        ->assertSessionHasErrors(['file' => 'Upload a file of up to 10 MB.']);

    expect(KycDocument::query()->count())->toBe(0);
});

it('refuses a picture too large to open safely before decoding it', function (): void {
    $user = kycBorrower();

    uploadAs($user, KycDocumentType::Nrc, realUpload('bomb.png', pngClaiming(10000, 10000)))
        ->assertSessionHasErrors(['file' => 'This photo is too large. Upload a photo of up to 40 megapixels.']);

    expect(KycDocument::query()->count())->toBe(0);
});

it('refuses a damaged picture', function (): void {
    $user = kycBorrower();
    $broken = substr(jpegBytes(200, 200), 0, 300);

    uploadAs($user, KycDocumentType::Nrc, realUpload('broken.jpg', $broken))
        ->assertSessionHasErrors('file');

    expect(KycDocument::query()->count())->toBe(0);
});

it('refuses the same file twice', function (): void {
    $user = kycBorrower();

    uploadAs($user, KycDocumentType::Payslip, pdfUpload('a.pdf', 'same'))->assertSessionHasNoErrors();
    uploadAs($user, KycDocumentType::Payslip, pdfUpload('b.pdf', 'same'))
        ->assertSessionHasErrors(['file' => 'You already uploaded this file.']);

    expect(KycDocument::query()->count())->toBe(1);
});

it('refuses more files of a type than it needs', function (): void {
    $user = kycBorrower();

    uploadAs($user, KycDocumentType::Nrc, pdfUpload('front.pdf', 'front'))->assertSessionHasNoErrors();
    uploadAs($user, KycDocumentType::Nrc, pdfUpload('back.pdf', 'back'))->assertSessionHasNoErrors();
    uploadAs($user, KycDocumentType::Nrc, pdfUpload('third.pdf', 'third'))
        ->assertSessionHasErrors(['file' => 'You have uploaded all the files needed here. Remove one to add another.']);

    expect(KycDocument::query()->count())->toBe(2);
});

it('asks for a document type the app knows', function (): void {
    $user = kycBorrower();

    $this->actingAs($user, 'borrower')
        ->post('/app/documents', ['type' => 'passport', 'file' => pdfUpload()])
        ->assertSessionHasErrors(['type' => 'Choose which document you are uploading.']);
});

it('submits KYC for review once every required file is uploaded', function (): void {
    $user = kycBorrower();
    $uploads = [
        [KycDocumentType::Nrc, 'nrc'],
        [KycDocumentType::Payslip, 'payslip 1'],
        [KycDocumentType::Payslip, 'payslip 2'],
        [KycDocumentType::BankStatement, 'statement'],
        [KycDocumentType::ProofOfResidence, 'residence'],
    ];

    foreach ($uploads as [$type, $marker]) {
        uploadAs($user, $type, pdfUpload('file.pdf', $marker))->assertSessionHas('status', 'Your file was uploaded.');
    }

    expect($user->borrower()->sole()->kyc_status)->toBe(KycStatus::NotSubmitted);

    uploadAs($user, KycDocumentType::Payslip, pdfUpload('file.pdf', 'payslip 3'))
        ->assertSessionHas('status', 'All your documents are uploaded and submitted for review.');

    expect($user->borrower()->sole()->kyc_status)->toBe(KycStatus::Submitted);
});

it('does not let documents change while they are reviewed or once approved', function (KycStatus $status): void {
    $user = kycBorrower($status);
    $document = KycDocument::factory()->create(['borrower_id' => $user->borrower()->sole()->id]);

    uploadAs($user, KycDocumentType::Nrc, pdfUpload())
        ->assertSessionHasErrors(['file' => 'Your documents cannot be changed at this stage.']);

    $this->actingAs($user, 'borrower')
        ->from('/app/documents')
        ->delete("/app/documents/{$document->id}")
        ->assertSessionHasErrors(['file' => 'Your documents cannot be changed at this stage.']);

    expect(KycDocument::query()->count())->toBe(1);
})->with([KycStatus::Submitted, KycStatus::Approved]);

it('lets the borrower replace files that were not accepted, then submits again', function (): void {
    $user = kycBorrower(KycStatus::Rejected);
    $borrower = $user->borrower()->sole();

    KycDocument::factory()->create(['borrower_id' => $borrower->id, 'type' => KycDocumentType::Nrc, 'review_status' => DocumentReviewStatus::Rejected, 'rejection_reason' => 'The photo is blurred.']);
    KycDocument::factory()->count(3)->create(['borrower_id' => $borrower->id, 'type' => KycDocumentType::Payslip, 'review_status' => DocumentReviewStatus::Accepted]);
    KycDocument::factory()->create(['borrower_id' => $borrower->id, 'type' => KycDocumentType::BankStatement, 'review_status' => DocumentReviewStatus::Accepted]);
    KycDocument::factory()->create(['borrower_id' => $borrower->id, 'type' => KycDocumentType::ProofOfResidence, 'review_status' => DocumentReviewStatus::Accepted]);

    $this->actingAs($user, 'borrower')
        ->get('/app/documents')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('types.0.complete', false)
            ->where('types.0.documents.0.reviewStatus', 'rejected')
            ->where('types.0.documents.0.rejectionReason', 'The photo is blurred.')
            ->where('types.0.documents.0.canRemove', false)
            ->where('types.1.complete', true)
            ->where('types.1.canUpload', false));

    uploadAs($user, KycDocumentType::Nrc, pdfUpload('new-nrc.pdf', 'clear copy'))
        ->assertSessionHas('status', 'All your documents are uploaded and submitted for review.');

    expect($borrower->refresh()->kyc_status)->toBe(KycStatus::Submitted);
});

it('lets the borrower remove a file nobody has reviewed yet', function (): void {
    $user = kycBorrower();
    uploadAs($user, KycDocumentType::Nrc, pdfUpload());
    $document = KycDocument::query()->sole();

    $this->actingAs($user, 'borrower')
        ->from('/app/documents')
        ->delete("/app/documents/{$document->id}")
        ->assertRedirect('/app/documents')
        ->assertSessionHas('status', 'Your file was removed.');

    expect(KycDocument::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing($document->path);
});

it('keeps files that were already reviewed', function (): void {
    $user = kycBorrower(KycStatus::Rejected);
    $document = KycDocument::factory()->create([
        'borrower_id' => $user->borrower()->sole()->id,
        'review_status' => DocumentReviewStatus::Accepted,
    ]);

    $this->actingAs($user, 'borrower')
        ->from('/app/documents')
        ->delete("/app/documents/{$document->id}")
        ->assertSessionHasErrors('file');

    expect($document->exists())->toBeTrue();
});

// CLAUDE.md section 10, rule 4: borrower A cannot see or change borrower B's files.
it('never shows or removes another borrower\'s file', function (): void {
    $owner = kycBorrower();
    uploadAs($owner, KycDocumentType::Nrc, pdfUpload());
    $document = KycDocument::query()->sole();
    $other = kycBorrower();

    $this->actingAs($other, 'borrower')
        ->get('/app/documents')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('types.0.documents', []));

    $this->actingAs($other, 'borrower')
        ->get(URL::temporarySignedRoute('borrower.documents.show', now()->addMinutes(5), ['document' => $document->id]))
        ->assertForbidden();

    $this->actingAs($other, 'borrower')->delete("/app/documents/{$document->id}")->assertForbidden();

    expect(KycDocument::query()->count())->toBe(1);
});

it('serves the borrower their own file as a download through a signed link', function (): void {
    $user = kycBorrower();
    uploadAs($user, KycDocumentType::Nrc, pdfUpload());
    $document = KycDocument::query()->sole();

    $response = $this->actingAs($user, 'borrower')
        ->get(URL::temporarySignedRoute('borrower.documents.show', now()->addMinutes(5), ['document' => $document->id]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertDownload('document.pdf');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->streamedContent())->toBe(storedBytes($document));
});

it('never serves a file without a valid signature', function (): void {
    $user = kycBorrower();
    uploadAs($user, KycDocumentType::Nrc, pdfUpload());
    $document = KycDocument::query()->sole();
    $signed = URL::temporarySignedRoute('borrower.documents.show', now()->addMinutes(5), ['document' => $document->id]);

    foreach (["/app/documents/{$document->id}", $signed.'0'] as $url) {
        $this->actingAs($user, 'borrower')
            ->get($url)
            ->assertRedirect('/app/documents')
            ->assertSessionHas('status', 'This download link has expired. Choose Download file again.');
    }
});

it('stops a link working after 5 minutes', function (): void {
    $user = kycBorrower();
    uploadAs($user, KycDocumentType::Nrc, pdfUpload());
    $document = KycDocument::query()->sole();

    $this->actingAs($user, 'borrower')
        ->get('/app/documents')
        ->assertInertia(function (AssertableInertia $page) use ($user): void {
            $url = $page->toArray()['props']['types'][0]['documents'][0]['url'];

            $this->travel(4)->minutes();
            $this->actingAs($user, 'borrower')->get($url)->assertOk();

            $this->travel(2)->minutes();
            $this->actingAs($user, 'borrower')->get($url)->assertRedirect('/app/documents');
        });

    expect($document->exists())->toBeTrue();
});

it('keeps files out of reach of any public address', function (): void {
    $user = kycBorrower();
    uploadAs($user, KycDocumentType::Nrc, pdfUpload());
    $path = KycDocument::query()->sole()->path;

    $this->get('/storage/'.$path)->assertNotFound();
    $this->get('/'.$path)->assertNotFound();
    $this->get('/storage/private/'.$path)->assertNotFound();

    expect(config('filesystems.disks.local.root'))->toBe(storage_path('app/private'));
});

// SECURITY.md item 7: 20 uploads an hour for each borrower.
it('allows 20 uploads an hour, then answers with a 429', function (): void {
    $user = kycBorrower();

    foreach (range(1, 20) as $attempt) {
        $this->actingAs($user, 'borrower')->post('/app/documents', ['type' => 'nrc'])->assertSessionHasErrors('file');
    }

    $this->actingAs($user, 'borrower')->post('/app/documents', ['type' => 'nrc'])->assertStatus(429);

    // Another borrower has their own allowance.
    $this->actingAs(kycBorrower(), 'borrower')->post('/app/documents', ['type' => 'nrc'])->assertSessionHasErrors('file');
});
