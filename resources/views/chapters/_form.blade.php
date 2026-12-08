@csrf

<label for="number">Numéro du chapitre</label>
<input id="number" type="number" name="number" min="1"
       value="{{ old('number', $chapter->number ?? $nextNumber ?? 1) }}" required>
@error('number') <p class="error">{{ $message }}</p> @enderror

<label for="title">Titre (facultatif)</label>
<input id="title" name="title" value="{{ old('title', $chapter->title ?? '') }}">
@error('title') <p class="error">{{ $message }}</p> @enderror

<label for="source_url">Lien source (facultatif)</label>
<input id="source_url" type="url" name="source_url"
       value="{{ old('source_url', $chapter->source_url ?? '') }}"
       placeholder="https://exemple.com/manga/chapter/1">
@error('source_url') <p class="error">{{ $message }}</p> @enderror

<button type="submit" class="btn">Enregistrer</button>