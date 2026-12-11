<?php

namespace Modules\Rental\Listeners;

use App\Models\User;
use App\Support\Storage\FileStorage;
use Modules\Rental\Entities\RentalCustomerDocument;

/**
 * A customer's driving licence and identity documents are personal data: when the account is
 * removed (UserService::removeAccount or any other `$user->delete()`), their rows and files go too.
 * Trips keep only the document ids they were booked with.
 */
class DeleteCustomerDocuments
{
    public function handle(User $user): void
    {
        $documents = RentalCustomerDocument::where('user_id', $user->id)->get(['id', 'images']);

        foreach ($documents as $document) {
            foreach ((array) $document->images as $file) {
                if (is_array($file) && ! empty($file['name'])) {
                    FileStorage::delete(RentalCustomerDocument::IMAGE_DIR.'/', $file['name']);
                }
            }
        }

        RentalCustomerDocument::whereKey($documents->modelKeys())->delete();
    }
}
