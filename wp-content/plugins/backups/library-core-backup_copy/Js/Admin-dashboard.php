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
                        <span class="status">${online ? 'Online ✅' : 'Offline ❌'}</span>
                    </div>
                `);
                dashboard.append(card);
            }
        });
    }

    fetchStatus();
    setInterval(fetchStatus, 30000); // refresh every 30s
});