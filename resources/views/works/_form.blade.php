@csrf

<label for="title">Titre</label>
<input id="title" name="title" value="{{ old('title', $work->title ?? '') }}" required>
@error('title') <p class="error">{{ $message }}</p> @enderror

<label for="source_lang">Langue source</label>
<select id="source_lang" name="source_lang">
    @foreach (config('scanlation.language_pairs') as $source => $targets)
        <option value="{{ $source }}" @selected(old('source_lang', $work->source_lang ?? 'en') === $source)>
            {{ config('scanlation.languages')[$source] }}
        </option>
    @endforeach
</select>

<label for="target_lang">Langue cible</label>
<select id="target_lang" name="target_lang">
    @foreach (config('scanlation.language_pairs') as $targets)
        @foreach ($targets as $target)
            <option value="{{ $target }}" @selected(old('target_lang', $work->target_lang ?? 'fr') === $target)>
                {{ config('scanlation.languages')[$target] }}
            </option>
        @endforeach
    @endforeach
</select>

<label for="description">Description (facultatif)</label>
<textarea id="description" name="description" rows="4">{{ old('description', $work->description ?? '') }}</textarea>
@error('description') <p class="error">{{ $message }}</p> @enderror

<button type="submit" class="btn">Enregistrer</button>