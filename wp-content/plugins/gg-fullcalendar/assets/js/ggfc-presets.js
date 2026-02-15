(function () {
  /**
   * GG FullCalendar Presets
   * These define common configurations for different calendar use cases.
   */
  
  const TIME_FMT = { 
    hour: 'numeric', 
    minute: '2-digit', 
    meridiem: 'short' 
  };

  window.GGFC_PRESETS = {
    // Standard Monthly View
    month: {
      initialView: 'dayGridMonth',
      editable: false,
      selectable: false,
      dayMaxEvents: true,
      navLinks: true,
      nowIndicator: true,
      businessHours: true
    },

    // Agenda / List View
    list: {
      initialView: 'listWeek',
      nowIndicator: true,
      eventTimeFormat: TIME_FMT,
      noEventsContent: 'No scheduled items in this range.'
    },

    // Weekly Time Grid
    week: {
      initialView: 'timeGridWeek',
      nowIndicator: true,
      scrollTime: '08:00:00',
      slotMinTime: '06:00:00',
      slotMaxTime: '22:00:00',
      eventTimeFormat: TIME_FMT
    },

    // Specialized Modal behavior preset
    modal: {
      initialView: 'timeGridWeek',
      nowIndicator: true,
      eventTimeFormat: TIME_FMT,
      eventClick: function (info) {
        info.jsEvent.preventDefault();
        const ex = info.event.extendedProps || {};
        window.GGFC_openModal({
          title: info.event.title,
          start: info.event.start,
          end: info.event.end,
          url: info.event.url,
          source: ex.source || ex.source_system || ex.origin || null,
          _returnFocusEl: info.el
        });
      }
    },

    // Selectable range (for booking or scheduling)
    selectable: {
      initialView: 'timeGridWeek',
      selectable: true,
      selectMirror: true,
      nowIndicator: true,
      select: function (selectionInfo) {
        window.GGFC_openModal({
          title: 'New Selection',
          start: selectionInfo.start,
          end: selectionInfo.end,
          url: null,
          source: null
        });
      }
    },

    // Background events (subtle highlights)
    background: {
      initialView: 'dayGridMonth',
      nowIndicator: true
    }
  };
})();
