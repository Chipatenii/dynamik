<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Employers\Actions\ReplaceSignedMou;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Support\SignedMou;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadSignedMouRequest;
use App\Http\Support\CurrentStaff;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * An employer's signed MOU, for staff who manage employers (PHASES.md P1-D5).
 */
final class EmployerMouController extends Controller
{
    public function store(UploadSignedMouRequest $request, Employer $employer, ReplaceSignedMou $replace): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        try {
            $replace->handle($employer, CurrentStaff::user($request), $request->signedMou());
        } catch (UnreadableDocument $exception) {
            return back()->withErrors(['signed_mou' => $exception->tooLarge
                ? Text::get('kyc.image_too_large', ['megapixels' => Config::integer('kyc.image_max_megapixels')])
                : Text::get('kyc.file_unreadable')]);
        }

        return back()->with('status', Text::get('admin.signed_mou_saved'));
    }

    /**
     * Streams the file as a download, never shown inline (SECURITY.md item 6). The route
     * also needs a valid signature.
     */
    public function show(Employer $employer): StreamedResponse
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        $path = $employer->signed_mou_path;

        abort_if($path === null || ! SignedMou::disk()->exists($path), 404);

        return SignedMou::disk()->download($path, 'signed-mou-'.$employer->id.'.'.$employer->signedMouExtension(), [
            'Content-Type' => (string) $employer->signed_mou_mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
