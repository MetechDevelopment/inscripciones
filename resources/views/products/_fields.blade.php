                <div class="grid gap-4 2xl:grid-cols-12">
                    <flux:field class="2xl:col-span-2">
                        <flux:label for="product_id">Id.</flux:label>
                        <flux:input id="product_id" name="product_id" value="{{ old('product_id', $product?->product_id) }}" :readonly="$editing" required />
                        <flux:error name="product_id" />
                    </flux:field>

                    <flux:field class="2xl:col-span-10">
                        <flux:label for="name">Nombre</flux:label>
                        <flux:input id="name" name="name" value="{{ old('name', $product?->name) }}" required autofocus />
                        <flux:error name="name" />
                    </flux:field>
                </div>

                <flux:field>
                    <flux:label for="status">Inscripciones API</flux:label>
                    <flux:select id="status" name="status" required>
                        <flux:select.option value="active" :selected="old('status', $product?->status ?? 'active') === 'active'">Activas</flux:select.option>
                        <flux:select.option value="inactive" :selected="old('status', $product?->status ?? 'active') === 'inactive'">Desactivadas</flux:select.option>
                    </flux:select>
                    <flux:description>Desactivar solo impide nuevas inscripciones desde la API. El producto sigue visible y sus entradas se pueden verificar.</flux:description>
                    <flux:error name="status" />
                </flux:field>

                <flux:field>
                    <flux:label for="url">URL</flux:label>
                    <flux:description>URL de la web del producto (ej: https://foro.expansion.com)</flux:description>
                    <flux:input id="url" name="url" value="{{ old('url', $product?->url) }}" required />
                    <flux:error name="url" />
                </flux:field>

                <flux:field>
                    <flux:label for="description">Descripción</flux:label>
                    <flux:textarea id="description" name="description" rows="5">{{ old('description', $product?->description) }}</flux:textarea>
                    <flux:error name="description" />
                </flux:field>

                <div class="grid gap-4 xl:grid-cols-3">
                    <flux:field>
                        <flux:label for="campaign_id">Campaña</flux:label>
                        <flux:select id="campaign_id" name="campaign_id" required>
                            @foreach ($campaigns as $campaign)
                                <flux:select.option value="{{ $campaign->id }}" :selected="(string) old('campaign_id', $product?->campaign_id) === (string) $campaign->id">
                                    {{ $campaign->name }}
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="campaign_id" />
                    </flux:field>

                    <flux:field>
                        <flux:label for="price">Precio</flux:label>
                        <flux:description>Decimal con punto. Ej: 200.50</flux:description>
                        <flux:input id="price" name="price" value="{{ old('price', $product?->price) }}" />
                        <flux:error name="price" />
                    </flux:field>

                    <flux:field>
                        <flux:label for="mode">Modalidad</flux:label>
                        <flux:select id="mode" name="mode" required>
                            <flux:select.option value="presencial" :selected="old('mode', $product?->mode) === 'presencial'">Presencial</flux:select.option>
                            <flux:select.option value="online" :selected="old('mode', $product?->mode) === 'online'">Online</flux:select.option>
                        </flux:select>
                        <flux:error name="mode" />
                    </flux:field>
                </div>

                <flux:field>
                    <flux:label for="place">Lugar de celebración</flux:label>
                    <flux:input id="place" name="place" value="{{ old('place', $product?->place) }}" />
                    <flux:error name="place" />
                </flux:field>

                <div class="grid gap-4 xl:grid-cols-2">
                    <flux:field>
                        <flux:label for="start_date">Fecha de inicio</flux:label>
                        <flux:input id="start_date" name="start_date" type="datetime-local"
                            value="{{ old('start_date', $product?->start_date?->format('Y-m-d\\TH:i')) }}" required />
                        <flux:error name="start_date" />
                    </flux:field>

                    <flux:field>
                        <flux:label for="end_date">Fecha de fin</flux:label>
                        <flux:input id="end_date" name="end_date" type="datetime-local" value="{{ old('end_date', $product?->end_date?->format('Y-m-d\\TH:i')) }}"
                            required />
                        <flux:error name="end_date" />
                    </flux:field>
                </div>

                <div class="grid gap-4 xl:grid-cols-2">
                    <flux:field>
                        <flux:label for="first_action">Acción inicial</flux:label>
                        <flux:select id="first_action" name="first_action">
                            <flux:select.option value="" :selected="old('first_action', $product?->first_action) === null || old('first_action', $product?->first_action) === ''">Revisión manual</flux:select.option>
                            <flux:select.option value="accept" :selected="old('first_action', $product?->first_action) === 'accept'">Aceptar automáticamente</flux:select.option>
                            <flux:select.option value="pay" :selected="old('first_action', $product?->first_action) === 'pay'">Aceptar y marcar como pagada</flux:select.option>
                        </flux:select>
                        <flux:error name="first_action" />
                    </flux:field>

                    <flux:field>
                        <flux:label for="max_quantity">Cantidad máxima</flux:label>
                        <flux:input id="max_quantity" name="max_quantity" type="number" min="0" step="1" value="{{ old('max_quantity', $product?->max_quantity) }}" placeholder="Sin límite" />
                        <flux:description>Deja el campo vacío o indica 0 para permitir cualquier cantidad por usuario.</flux:description>
                        <flux:error name="max_quantity" />
                    </flux:field>
                </div>
