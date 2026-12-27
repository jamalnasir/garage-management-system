@props(['make' => null, 'model' => null, 'modelsUrl'])

@php
    use App\Models\VehicleMake;

    // What the form should show: what was just submitted, or else what is saved.
    $chosenMake = old('make') === '__other' ? old('make_other') : old('make', $make);
    $chosenModel = old('model') === '__other' ? old('model_other') : old('model', $model);

    $makes = VehicleMake::orderBy('name')->pluck('name');
    $listedMake = $makes->first(fn (string $name) => mb_strtolower($name) === mb_strtolower((string) $chosenMake));

    $models = $listedMake ? VehicleMake::named($listedMake)->models()->pluck('name') : collect();
    $listedModel = $models->first(fn (string $name) => mb_strtolower($name) === mb_strtolower((string) $chosenModel));

    $makeIsOther = filled($chosenMake) && ! $listedMake;
    $modelIsOther = filled($chosenModel) && ! $listedModel;
@endphp

{{-- Make and model as linked dropdowns. Choosing a make loads its models.
     "Not listed" opens a box to type a name, which the list then learns.
     Without JavaScript the typing boxes stay visible, so the form still works. --}}
<div {{ $attributes->class('grid gap-4 sm:grid-cols-2') }} data-vehicle-picker data-models-url="{{ $modelsUrl }}">
    <div>
        <label for="make" class="field-label">Make</label>
        <select id="make" name="make" class="input" required data-make>
            <option value="">Choose a make</option>
            @foreach ($makes as $name)
                <option value="{{ $name }}" @selected($listedMake === $name)>{{ $name }}</option>
            @endforeach
            <option value="__other" @selected($makeIsOther)>Not listed, type it in</option>
        </select>
        <div class="mt-2" data-make-other>
            <label for="make_other" class="sr-only">Make, if it is not in the list</label>
            <input id="make_other" name="make_other" type="text" maxlength="60" value="{{ $makeIsOther ? $chosenMake : '' }}" class="input" placeholder="Type the make">
        </div>
        @error('make')
            <p class="field-error">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="model" class="field-label">Model</label>
        <select id="model" name="model" class="input" required data-model data-chosen="{{ $listedModel }}">
            <option value="">{{ $listedMake || $makeIsOther ? 'Choose a model' : 'Choose a make first' }}</option>
            @foreach ($models as $name)
                <option value="{{ $name }}" @selected($listedModel === $name)>{{ $name }}</option>
            @endforeach
            <option value="__other" @selected($modelIsOther || ($makeIsOther && filled($chosenModel)))>Not listed, type it in</option>
        </select>
        <div class="mt-2" data-model-other>
            <label for="model_other" class="sr-only">Model, if it is not in the list</label>
            <input id="model_other" name="model_other" type="text" maxlength="60" value="{{ $modelIsOther || $makeIsOther ? $chosenModel : '' }}" class="input" placeholder="Type the model">
        </div>
        @error('model')
            <p class="field-error">{{ $message }}</p>
        @enderror
    </div>
</div>
