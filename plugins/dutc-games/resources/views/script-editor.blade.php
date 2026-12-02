<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        wire:ignore
        x-data="{ state: $wire.$entangle(@js($getStatePath())), ready: false }"
        x-init="
            const vs = 'https://cdnjs.cloudflare.com/ajax/libs/monaco-editor/0.49.0/min/vs';
            {{-- The editor is kept on the element, not in Alpine's data: Alpine would watch every part of it. --}}
            const box = $refs.box;
            const start = () => {
                require.config({ paths: { vs } });
                if (!window.MonacoEnvironment) {
                    const worker = URL.createObjectURL(new Blob([`self.MonacoEnvironment = { baseUrl: '${vs.replace('/vs', '')}' }; importScripts('${vs}/base/worker/workerMain.min.js');`], { type: 'text/javascript' }));
                    window.MonacoEnvironment = { getWorkerUrl: () => worker };
                }
                require(['vs/editor/editor.main'], () => {
                    if (!box.isConnected || box.editor) return;
                    monaco.editor.defineTheme('custom', {{ $editorTheme() }});
                    box.editor = monaco.editor.create(box, {
                        value: state ?? '',
                        language: @js($getLanguage()->value),
                        theme: localStorage.getItem('theme') === 'light' ? 'iPlastic' : 'custom',
                        fontSize: 13,
                        lineNumbersMinChars: 3,
                        automaticLayout: true,
                        minimap: { enabled: false },
                        scrollBeyondLastLine: false,
                        wordWrap: 'on',
                        readOnly: @js($isDisabled()),
                        ariaLabel: @js($getLabel()),
                    });
                    box.editor.onDidChangeModelContent(() => state = box.editor.getValue());
                    ready = true;
                });
            };
            $watch('state', (text) => {
                if (box.editor && box.editor.getValue() !== (text ?? '')) box.editor.setValue(text ?? '');
            });
            if (typeof _amdLoaderGlobal !== 'undefined') {
                start();
            } else {
                window.dutcMonaco ??= new Promise((done, failed) => {
                    const script = document.createElement('script');
                    script.src = vs + '/loader.min.js';
                    script.onload = done;
                    script.onerror = failed;
                    document.head.appendChild(script);
                });
                window.dutcMonaco.then(start).catch(() => {});
            }
        "
        style="height: 220px; border-radius: 8px; overflow: hidden"
    >
        <div x-ref="box" x-show="ready" style="height: 100%"></div>
        {{-- Until the editor is there, or when its website cannot be reached. --}}
        <textarea x-show="!ready" x-model="state" aria-label="{{ $getLabel() }}" class="fi-input" style="height: 100%; width: 100%; font-family: monospace; font-size: 13px" @disabled($isDisabled())></textarea>
    </div>
</x-dynamic-component>
