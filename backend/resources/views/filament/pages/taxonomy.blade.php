<x-filament-panels::page>
    <p class="text-sm text-gray-500 dark:text-gray-400">
        Read-only. Sectors and countries are defined in <code>config/taxonomy.php</code>, with their labels in
        <code>lang/&lt;locale&gt;/taxonomy.php</code> (backend) and the frontend's message files.
    </p>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-filament::section heading="Sectors ({{ count($sectors) }})">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-500 dark:text-gray-400">
                        <th class="py-2 font-medium">Key</th>
                        <th class="py-2 font-medium">Label (en)</th>
                        <th class="py-2 text-right font-medium">Companies</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @foreach ($sectors as $sector)
                        <tr>
                            <td class="py-2 font-mono text-xs">{{ $sector['key'] }}</td>
                            <td class="py-2">
                                {{ $sector['label'] }}
                                @if ($sector['missing'])
                                    <span class="ml-1 text-xs text-danger-600 dark:text-danger-400">missing: {{ implode(', ', $sector['missing']) }}</span>
                                @endif
                            </td>
                            <td class="py-2 text-right tabular-nums">{{ number_format($sector['companies']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>

        <x-filament::section heading="Countries ({{ count($countries) }})">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-500 dark:text-gray-400">
                        <th class="py-2 font-medium">Code</th>
                        <th class="py-2 text-right font-medium">Companies</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @foreach ($countries as $country)
                        <tr>
                            <td class="py-2 font-mono text-xs">{{ $country['key'] }}</td>
                            <td class="py-2 text-right tabular-nums">{{ number_format($country['companies']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    </div>
</x-filament-panels::page>
