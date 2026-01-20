<?php

namespace App\Http\Controllers\Api\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use App\Models\Client;
use App\Models\DeletedUser;
use App\Models\Otp;
class DeleteAccountController extends Controller
{
    public function deleteAccount(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $client = Client::where('id', auth()->user()->id)->first();

        if (!$client) {
            return response()->json([
                'status' => false,
                'message' => 'Client not found',
            ], 404);
        }

        $deletedUser = DeletedUser::create([
            'client_id' => $client->id,
            'reason' => $request->reason,
            'name' => $client->name,
            'email' => $client->email,
            'phone' => $client->phone,
            'deleted_at' => now(),
        ]);

        $client->delete(); 

        // Delete OTPs associated with the client phone number
        Otp::where('phone', $client->phone)->delete();

        if (!$deletedUser) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to delete account',
            ], 500);
        }

        return response()->json([
            'status' => true,
            'message' => 'Account deleted successfully',
        ]);
    }
}
