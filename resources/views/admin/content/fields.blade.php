@foreach ($cfg['fields'] as $name => $f)
    <div class="{{ $f['type'] === 'textarea' || $f['type'] === 'url' ? 'sm:col-span-2' : '' }}">
        <label class="label">{{ $f['label'] }}</label>
        @php $val = $item ? $item->$name : old($name); @endphp
        @if ($f['type'] === 'textarea')
            <textarea name="{{ $name }}" rows="3" class="input" @if(in_array('required', $f['rules'], true)) required @endif>{{ $val }}</textarea>
        @elseif ($f['type'] === 'select')
            <select name="{{ $name }}" class="input">
                @foreach ($f['options'] as $ov => $ol)<option value="{{ $ov }}" @selected($val === $ov)>{{ $ol }}</option>@endforeach
            </select>
        @else
            <input name="{{ $name }}" type="{{ $f['type'] }}" value="{{ $val }}" @isset($f['step']) step="{{ $f['step'] }}" @endisset class="input" @if(in_array('required', $f['rules'], true)) required @endif>
        @endif
    </div>
@endforeach
