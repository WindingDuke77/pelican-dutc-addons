{{-- DUTC Files: "Upload folder". Hands the chosen folder to Pelican's own uploader, in the same shape it uses for a
     dropped folder, so progress, retries and the upload list all work as usual. --}}
<input type="file" id="dutc-folder-input" class="hidden" webkitdirectory multiple
       data-server="{{ $serverUuid }}"
       x-data
       x-on:change="
           const input = $event.target;
           const serverUuid = input.dataset.server;
           const basePath = decodeURIComponent(location.pathname.split('/files/').slice(1).join('/files/').replace(/^\/+|\/+$/g, ''));
           const directories = new Set();
           const files = [...input.files].map((file) => {
               const relative = file.webkitRelativePath || file.name;
               const dir = relative.includes('/') ? relative.slice(0, relative.lastIndexOf('/')) : '';
               for (let d = dir; d; d = d.includes('/') ? d.slice(0, d.lastIndexOf('/')) : '') directories.add(d);
               return { file, path: dir, basePath, serverUuid };
           });
           if (files.length) {
               input.dispatchEvent(new CustomEvent('server-file-upload', {
                   bubbles: true,
                   detail: { files, directories: [...directories].sort().map((path) => ({ path, basePath, serverUuid })) },
               }));
           }
           input.value = '';
       ">
