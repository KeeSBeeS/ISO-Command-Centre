{{--
    Photo gallery with an upload form. Needs $customer, $photos, $ownerType, $ownerId.
    Photos are shrunk in the browser before upload (shared hosting caps upload sizes),
    then resized again on the server. They are only served through a permission check.
--}}
@php
    $user = auth()->user();
    $canAddPhotos = $user->hasPermission('assets.create');
    $canDeletePhotos = $user->hasPermission('assets.delete');
@endphp
<div class="photo-grid">
    @forelse($photos as $photo)
        <figure class="photo">
            <a href="{{ route('clients.photos.show', [$customer, $photo, 'full']) }}" target="_blank" rel="noopener" aria-label="Open photo{{ $photo->caption ? ': '.$photo->caption : '' }} full size">
                <img src="{{ route('clients.photos.show', [$customer, $photo, 'thumb']) }}" alt="{{ $photo->caption ?: 'Photo' }}" loading="lazy">
            </a>
            <figcaption>
                <span>{{ $photo->caption ?: optional($photo->created_at)->format('d M Y') }}</span>
                @if($canDeletePhotos)
                    <form method="post" action="{{ route('clients.photos.destroy', [$customer, $photo]) }}" onsubmit="return confirm('Delete this photo?')">@csrf @method('DELETE')
                        <button class="btn danger photo-delete" type="submit" aria-label="Delete photo" title="Delete photo"><x-icon name="trash" size="16" /></button>
                    </form>
                @endif
            </figcaption>
        </figure>
    @empty
        <p class="muted small" style="margin:0">No photos yet.</p>
    @endforelse
</div>
@if($canAddPhotos)
    <form method="post" action="{{ route('clients.photos.store', $customer) }}" enctype="multipart/form-data" class="photo-upload" data-photo-form>
        @csrf
        <input type="hidden" name="owner_type" value="{{ $ownerType }}">
        <input type="hidden" name="owner_id" value="{{ $ownerId }}">
        <label class="btn" for="photos-{{ $ownerType }}-{{ $ownerId }}"><x-icon name="upload" size="18" /> Add photos</label>
        <input id="photos-{{ $ownerType }}-{{ $ownerId }}" class="visually-hidden-file" type="file" name="photos[]" accept="image/*" multiple data-shrink-photos>
        <input type="text" name="caption" placeholder="Caption (optional)" maxlength="255" aria-label="Photo caption" style="flex:1 1 180px">
        <button class="btn primary" type="submit">Upload</button>
        <span class="muted small" data-photo-status aria-live="polite"></span>
    </form>
@endif
@include('clients._photo_script')
