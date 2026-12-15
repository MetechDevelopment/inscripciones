<flux:field>
    <flux:label for="name">Nombre</flux:label>
    <flux:input id="name" name="name" value="{{ old('name', $campaign?->name) }}" required autofocus />
    <flux:error name="name" />
</flux:field>

<flux:field>
    <flux:label for="folder">Carpeta de plantillas</flux:label>
    <flux:description>Carpeta de las plantillas de correo. Al duplicar se conserva la original; puedes cambiarla antes de guardar.</flux:description>
    <flux:input id="folder" name="folder" value="{{ old('folder', $campaign?->folder) }}" required />
    <flux:error name="folder" />
</flux:field>

<div class="grid gap-4 xl:grid-cols-2">
    <flux:field>
        <flux:label for="image">Imagen (JPG/PNG)</flux:label>
        <flux:description>Para emails: ancho 600px. Máximo 1000 KB. Si ya hay imagen, se conserva salvo que subas otra.</flux:description>
        @if ($campaign?->image)
            <img src="{{ asset('storage/' . $campaign->image) }}" alt="Imagen actual de la campaña" class="h-12 w-auto rounded-lg object-cover">
        @endif
        <flux:input id="image" name="image" type="file" accept="image/jpeg,image/png" :required="!$campaign" />
        <flux:error name="image" />
        <flux:error name="source_campaign_id" />
    </flux:field>

    <flux:field>
        <flux:label for="partner_id">Cabecera</flux:label>
        <flux:select id="partner_id" name="partner_id" required>
            @foreach ($partners as $option)
                <flux:select.option value="{{ $option->id }}" :selected="(string) old('partner_id', $campaign?->partner_id) === (string) $option->id">{{ $option->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:error name="partner_id" />
    </flux:field>
</div>

<flux:field>
    <flux:label for="mailer">Servicio de correo</flux:label>
    <flux:select id="mailer" name="mailer" required>
        @foreach (array_keys(config('mail.mailers')) as $mailer)
            <flux:select.option value="{{ $mailer }}" :selected="old('mailer', $campaign?->mailer ?? config('mail.default')) === $mailer">{{ $mailer }}</flux:select.option>
        @endforeach
    </flux:select>
    <flux:error name="mailer" />
</flux:field>

<flux:field>
    <flux:label for="from_address">Email del remitente</flux:label>
    <flux:input id="from_address" name="from_address" type="email" value="{{ old('from_address', $campaign?->from_address) }}" required />
    <flux:error name="from_address" />
</flux:field>

<flux:field>
    <flux:label for="from_name">Nombre del remitente</flux:label>
    <flux:input id="from_name" name="from_name" type="text" value="{{ old('from_name', $campaign?->from_name) }}" required />
    <flux:error name="from_name" />
</flux:field>

<flux:field>
    <flux:label for="url">URL de campaña</flux:label>
    <flux:input id="url" name="url" type="url" value="{{ old('url', $campaign?->url) }}" required />
    <flux:error name="url" />
</flux:field>

<flux:field>
    <flux:label for="short_name">Nombre corto</flux:label>
    <flux:input id="short_name" name="short_name" type="text" value="{{ old('short_name', $campaign?->short_name) }}" required />
    <flux:error name="short_name" />
</flux:field>

<flux:field>
    <flux:label for="conditions">Condiciones</flux:label>
    <flux:textarea id="conditions" name="conditions" rows="5" required>{{ old('conditions', $campaign?->conditions) }}</flux:textarea>
    <flux:error name="conditions" />
</flux:field>

<flux:field>
    <flux:label for="legal">Texto legal</flux:label>
    <flux:textarea id="legal" name="legal" rows="5" required>{{ old('legal', $campaign?->legal) }}</flux:textarea>
    <flux:error name="legal" />
</flux:field>
