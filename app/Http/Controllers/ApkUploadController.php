<?php

namespace App\Http\Controllers;

use App\Models\ApkUpload;
use Illuminate\Http\Request;

class ApkUploadController extends Controller
{
    public function create()
    {
        $apkData = ApkUpload::first();
        return view('apk-upload',compact('apkData'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'apkFile' => 'required|file|mimetypes:application/vnd.android.package-archive,application/octet-stream,application/zip|max:102400',
            'versionCode' => 'required',
            'versionName' => 'required',
        ]);

        $file = $request->file('apkFile');
        
        // 🧩 Force .apk extension rakhiye
        $fileName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $storedPath = $file->storeAs('apk_files', $fileName . '.apk', 'public');
        $apk = ApkUpload::find($request->main_id);

        if ($apk) {
            $apk->update(['version_code' => $request->versionCode,'version_name' => $request->versionName,'whats_new' => $request->whats_new,'file_path' => $storedPath]);
        } else {
            ApkUpload::create([
                'version_code' => $request->versionCode,
                'version_name' => $request->versionName,
                'whats_new' => $request->whats_new,
                'file_path' => $storedPath,
            ]);
        }

        return back()->with('success', 'APK uploaded and saved successfully!')->with('file', $storedPath);
    }
}
