@extends('admin.layout.layout')
@section('title', 'Create Brochure | Trackag')

@section('content')
<main class="app-main">
    {{-- Page Header --}}
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">Create Brochure</h3>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end">
                        <li class="breadcrumb-item">
                            <a href="{{ route('brochure.index') }}">Brochure Master</a>
                        </li>
                        <li class="breadcrumb-item active">Add Brochure</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    {{-- Main Content --}}
    <div class="container-fluid">
        <div class="card card-primary card-outline">
            <div class="card-header">
                <h3 class="card-title">Add New Brochure</h3>
            </div>

            <div class="card-body">
                {{-- Flash Messages --}}
                @if (session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="alert alert-danger">{{ session('error') }}</div>
                @endif

                {{-- Form --}}
                <form id="brochure-upload-form" method="POST"
                      action="{{ route('brochure.store') }}"
                      enctype="multipart/form-data">
                    @csrf

                    <div class="row g-3">

                        {{-- State --}}
                        <div class="col-md-4">
                            <label class="form-label">
                                State <span class="text-danger">*</span>
                            </label>
                            <select name="state_id" class="form-select" required>
                                <option value="">-- Select State --</option>
                                @foreach ($states as $state)
                                    <option value="{{ $state->id }}"
                                        {{ old('state_id') == $state->id ? 'selected' : '' }}>
                                        {{ $state->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('state_id')
                                <div class="text-danger">{{ $message }}</div>
                            @enderror
                        </div>

                        {{-- PDF Upload --}}
                        <div class="col-md-4">
                            <label class="form-label">
                                Upload PDF <span class="text-danger">*</span>
                            </label>
                            <input type="file"
                                   name="pdf"
                                   class="form-control"
                                   accept="application/pdf"
                                   required>
                            <div class="form-text">PDF files up to 2 GB.</div>
                            @error('pdf')
                                <div class="text-danger">{{ $message }}</div>
                            @enderror
                        </div>

                    </div>

                    <div id="brochure-upload-error" class="alert alert-danger mt-3" role="alert" hidden></div>
                    <div id="brochure-upload-progress" class="mt-3" hidden>
                        <div id="brochure-upload-status" class="mb-2" role="status" aria-live="polite">Uploading: 0%</div>
                        <div class="progress" style="height: 24px;">
                            <div id="brochure-upload-bar" class="progress-bar progress-bar-striped progress-bar-animated"
                                 role="progressbar" aria-label="PDF upload progress" aria-valuemin="0" aria-valuemax="100"
                                 aria-valuenow="0" style="width: 0%;">0%</div>
                        </div>
                    </div>

                    {{-- Buttons --}}
                    <div class="mt-4">
                        <button id="brochure-save-button" type="submit" class="btn btn-primary">
                            Save
                        </button>
                        <a href="{{ route('brochure.index') }}"
                           class="btn btn-secondary">
                            Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</main>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('brochure-upload-form');
    if (!window.XMLHttpRequest || !window.FormData) return;
    const saveButton = document.getElementById('brochure-save-button');
    const progress = document.getElementById('brochure-upload-progress');
    const bar = document.getElementById('brochure-upload-bar');
    const status = document.getElementById('brochure-upload-status');
    const errorBox = document.getElementById('brochure-upload-error');
    let uploading = false;

    form.addEventListener('submit', event => {
        event.preventDefault();
        if (uploading || !form.reportValidity()) return;
        const body = new FormData(form);
        const controls = [...form.querySelectorAll('select, input[type="file"]')];
        const originalStates = controls.map(control => control.disabled);
        const xhr = new XMLHttpRequest();
        uploading = true;
        saveButton.disabled = true;
        saveButton.textContent = 'Uploading…';
        controls.forEach(control => { control.disabled = true; });
        errorBox.hidden = true;
        errorBox.textContent = '';
        progress.hidden = false;
        bar.classList.remove('bg-danger');
        bar.classList.add('progress-bar-animated');
        updateProgress(0);

        function updateProgress(percent) {
            bar.style.width = percent + '%';
            bar.textContent = percent + '%';
            bar.setAttribute('aria-valuenow', String(percent));
            status.textContent = 'Uploading: ' + percent + '%';
        }
        function fail(message) {
            uploading = false;
            saveButton.disabled = false;
            saveButton.textContent = 'Save';
            controls.forEach((control, index) => { control.disabled = originalStates[index]; });
            bar.classList.remove('progress-bar-animated');
            bar.classList.add('bg-danger');
            status.textContent = 'Upload could not be completed.';
            errorBox.textContent = message;
            errorBox.hidden = false;
        }
        xhr.upload.addEventListener('progress', event => {
            if (event.lengthComputable) updateProgress(Math.min(100, Math.floor(event.loaded / event.total * 100)));
        });
        xhr.upload.addEventListener('load', () => {
            updateProgress(100);
            status.textContent = 'Upload complete (100%). Processing…';
            saveButton.textContent = 'Processing…';
        });
        xhr.addEventListener('load', () => {
            let result;
            try { result = JSON.parse(xhr.responseText); } catch (_) { result = null; }
            if (xhr.status >= 200 && xhr.status < 300 && result && result.redirect_url) {
                bar.classList.remove('progress-bar-animated');
                status.textContent = 'Brochure saved successfully. Redirecting…';
                saveButton.textContent = 'Saved';
                window.location.assign(result.redirect_url);
                return;
            }
            if (xhr.status === 422 && result) {
                const messages = Object.values(result.errors || {}).flat();
                fail(messages.join(' ') || result.message || 'Please check the selected state and PDF file.');
            } else if (xhr.status === 413) {
                fail('The server rejected the file because it is too large. Please choose a smaller PDF.');
            } else if (xhr.status === 419 || xhr.status === 401) {
                fail('Your session has expired. Refresh the page and sign in again before uploading.');
            } else {
                fail('Could not confirm whether the brochure was saved. Check the Brochure list before trying again.');
            }
        });
        xhr.addEventListener('error', () => fail('Connection interrupted. Check the Brochure list before trying again.'));
        xhr.addEventListener('abort', () => fail('Upload interrupted. Check the Brochure list before trying again.'));
        try {
            xhr.open(form.method, form.action);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.send(body);
        } catch (_) {
            fail('Could not send the upload. Check your connection and try again.');
        }
    });
})();
</script>
@endpush
