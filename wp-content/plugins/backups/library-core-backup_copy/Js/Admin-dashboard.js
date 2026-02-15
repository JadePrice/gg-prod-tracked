jQuery(document).ready(function($){
    const dashboard = $('#glass-modules-dashboard');

    function fetchStatus() {
        $.post(glassModules.ajax_url, {action: 'glass_get_module_status'}, function(response){
            if(!response.success) return;

            dashboard.empty();
            for(const [mod, online] of Object.entries(response.data)){
                const card = $(`
                    <div class="glass-module-card ${online ? 'online' : 'offline'}">
                        <h2>${mod.charAt(0).toUpperCase() + mod.slice(1)}</h2>
                        <label class="switch">
                          <input type="checkbox" data-module="${mod}" ${online ? 'checked' : ''}>
                          <span class="slider round"></span>
                        </label>
                        <span class="status">${online ? 'Online ✅' : 'Offline ❌'}</span>
                    </div>
                `);
                dashboard.append(card);
            }
        });
    }

    // Handle toggle click
    dashboard.on('change', '.switch input', function(){
        const module = $(this).data('module');
        const status = $(this).is(':checked') ? 'on' : 'off';

        $.post(glassModules.ajax_url, {action: 'glass_toggle_module', module, status}, function(response){
            if(!response.success) return;

            fetchStatus(); // refresh after toggle
        });
    });

    fetchStatus();
    setInterval(fetchStatus, 30000);
});