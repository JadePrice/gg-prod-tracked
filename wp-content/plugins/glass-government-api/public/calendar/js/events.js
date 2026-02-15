document.addEventListener('DOMContentLoaded', function() {
  const calendarEl = document.getElementById('ue-calendar');
  if (!calendarEl) return;

  console.log("DOM loaded, starting calendar debug");

  fetch('/wp-json/ue/v1/events')
    .then(res => res.json())
    .then(data => {
      console.log("Raw events fetched:", data);

      // Step 1: Group events by start datetime
      const grouped = {};
      data.forEach(ev => {
        const key = ev.datetime;
        if (!grouped[key]) grouped[key] = [];
        grouped[key].push(ev);
      });
      console.log("Events grouped by datetime:", grouped);

      // Step 2: Build FullCalendar event objects
      const events = Object.entries(grouped).map(([datetime, evs]) => {
        // Combine titles
        let titleParts = evs.map(ev => {
          let t = ev.title;
          if (ev.canceled) t += ' ⚠️ Canceled';
          else if (ev.virtual && ev.hybrid) t += ' 🌐 Hybrid';
          else if (ev.virtual) t += ' 🌐 Virtual';
          return t;
        });

        // Combine URLs for tooltip
        let urls = evs.map(ev => ev.details_url || ev.source_url).filter(Boolean);

        // Combine locations
        let locations = evs.map(ev => ev.location).filter(Boolean);

        console.log("Creating event:", {
          datetime,
          titles: titleParts,
          urls,
          locations
        });

        return {
          title: titleParts.join(' + '), // shows multiple events in one line
          start: datetime,
          end: evs[0].end_datetime || null,
          url: urls[0] || null, // primary URL for click
          extendedProps: {
            allTitles: titleParts,
            allUrls: urls,
            allLocations: locations,
            allEvents: evs
          }
        };
      });

      console.log("Final events for calendar:", events);

      // Step 3: Initialize FullCalendar
      const calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        headerToolbar: {
          left: 'prev,next today',
          center: 'title',
          right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek'
        },
        events: events,
        eventDidMount: function(info) {
          // Tooltip with all info
          const titles = info.event.extendedProps.allTitles.join(', ');
          const locations = info.event.extendedProps.allLocations.join(', ');
          info.el.setAttribute('title', `${titles}\n${locations}`);
          info.el.setAttribute('aria-label', locations ? `${titles}. ${locations}` : titles);
        },
        eventClick: function(info) {
          const urls = info.event.extendedProps.allUrls;
          if (urls.length) {
            info.jsEvent.preventDefault();
            window.location.assign(urls[0]);
          }
          console.log("Event clicked:", info.event.extendedProps.allTitles);
        }
      });

      calendar.render();
      console.log("Calendar rendered with", events.length, "events");
    })
    .catch(err => console.error('Failed to load events:', err));
});
