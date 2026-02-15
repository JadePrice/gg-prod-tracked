document.addEventListener('DOMContentLoaded', function() {
  const calendarEl = document.getElementById('calendar');
  if (!calendarEl) return;

  fetch('/wp-json/ue/v1/events')
    .then(res => res.json())
    .then(data => {
      const events = data.map(ev => {
        let title = ev.title;
        let color = '#2B6CB0'; // default

        if(ev.canceled) {
          title += ' ⚠️ Canceled';
          color = '#E53E3E'; // red
        } else if(ev.virtual && ev.hybrid) {
          title += ' 🌐 Hybrid';
          color = '#ED8936'; // orange
        } else if(ev.virtual) {
          title += ' 🌐 Virtual';
          color = '#38A169'; // green
        }

        return {
          title: title,
          start: ev.datetime,
          end: ev.end_datetime || null,
          color: color,
          extendedProps: {
            location: ev.location,
            agenda: ev.agenda_url,
            minutes: ev.minutes_url,
            video: ev.video_url,
            details: ev.details_url
          }
        };
      });

      const calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        headerToolbar: {
          left: 'prev,next today',
          center: 'title',
          right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek'
        },
        events: events,
        eventDidMount: function(info) {
          if(info.event.extendedProps.location) {
            info.el.setAttribute('title', info.event.extendedProps.location);
          }
        },
        eventClick: function(info) {
          const ev = info.event.extendedProps;
          const modalHTML = `
            <div class="event-card">
              <h2>${info.event.title}</h2>
              <ul class="event-meta">
                ${ev.location ? `<li><strong>Location:</strong> ${ev.location}</li>` : ''}
                ${ev.agenda ? `<li><a href="${ev.agenda}" target="_blank">Agenda</a></li>` : ''}
                ${ev.minutes ? `<li><a href="${ev.minutes}" target="_blank">Minutes</a></li>` : ''}
                ${ev.video ? `<li><a href="${ev.video}" target="_blank">Video</a></li>` : ''}
                ${ev.details ? `<li><a href="${ev.details}" target="_blank">More Info</a></li>` : ''}
              </ul>
              <button id="event-modal-close">Close</button>
            </div>
          `;

          const overlay = document.createElement('div');
          overlay.className = 'event-modal-overlay';
          overlay.innerHTML = modalHTML;
          document.body.appendChild(overlay);

          document.getElementById('event-modal-close').addEventListener('click', () => {
            overlay.remove();
          });

          info.jsEvent.preventDefault();
        }
      });

      calendar.render();
    })
    .catch(err => console.error('Failed to load events:', err));
});
const events = data.map(ev => {
  let title = ev.title;
  let className = 'normal';
  if(ev.canceled) className = 'canceled';
  else if(ev.virtual && ev.hybrid) className = 'hybrid';
  else if(ev.virtual) className = 'virtual';

  return {
    title,
    start: ev.datetime,
    end: ev.end_datetime || null,
    url: ev.details_url || ev.source_url || null,
    classNames: [className],
    extendedProps: {
      location: ev.location,
      jurisdiction: ev.jurisdiction,
      agenda: ev.agenda_url,
      minutes: ev.minutes_url,
      video: ev.video_url,
      ical: ev.ical_url,
      event_id: ev.event_id
    }
  };
});