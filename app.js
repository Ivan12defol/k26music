(() => {
  const playlists = typeof PLAYLISTS !== "undefined" && Array.isArray(PLAYLISTS) ? PLAYLISTS : [];
  const escapeHTML = (value = "") => String(value).replace(/[&<>"']/g, (char) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[char]);
  const safeUrl = (value) => {
    if (typeof value !== "string" || !value.trim()) return "";
    try {
      const url = new URL(value, window.location.href);
      return ["https:", "http:", "file:"].includes(url.protocol) ? url.href : "";
    } catch {
      return "";
    }
  };
  const duration = (seconds) => {
    const value = Number(seconds);
    if (!Number.isFinite(value) || value < 0) return "—:—";
    return `${Math.floor(value / 60)}:${String(Math.floor(value % 60)).padStart(2, "0")}`;
  };
  const dateLabel = (value) => {
    if (!value) return "";
    const date = new Date(`${value}T12:00:00`);
    return Number.isNaN(date.getTime()) ? "" : new Intl.DateTimeFormat("ru-RU", { day: "numeric", month: "short", year: "numeric" }).format(date);
  };
  const platformName = (name) => name === "Spotify" ? "Spotify" : "SoundCloud";
  const artwork = (playlist, index, detail = false) => {
    const imageUrl = safeUrl(playlist.cover);
    const title = escapeHTML(playlist.title || "Без названия");
    const image = imageUrl ? `<img src="${escapeHTML(imageUrl)}" alt="Обложка плейлиста «${title}»">` : `<div class="cover-graphic"><div class="cover-title">${title}</div><div class="cover-index">CLASS MIX · ${String(index + 1).padStart(2, "0")}</div></div>`;
    return `<div class="${detail ? "detail-cover" : `cover cover-${index % 6}`}" aria-label="Обложка: ${title}"><div class="cover-art">${image}</div></div>`;
  };

  const grid = document.querySelector("#playlist-grid");
  if (grid) {
    const search = document.querySelector("#playlist-search");
    const empty = document.querySelector("#empty-state");
    const count = document.querySelector("#playlist-count");
    let activePlatform = "all";

    const render = () => {
      const query = search.value.trim().toLocaleLowerCase("ru");
      const matches = playlists.map((playlist, index) => ({ playlist, index })).filter(({ playlist }) => {
        const text = `${playlist.title || ""} ${playlist.author || ""} ${playlist.description || ""}`.toLocaleLowerCase("ru");
        return (!query || text.includes(query)) && (activePlatform === "all" || playlist.platform === activePlatform);
      });
      grid.innerHTML = matches.map(({ playlist, index }) => {
        const href = `playlist.html?id=${encodeURIComponent(playlist.id || "")}`;
        const description = playlist.description ? escapeHTML(playlist.description) : "Подборка нашего класса";
        const date = dateLabel(playlist.created_at);
        const cover = artwork(playlist, index);
        return `<article class="playlist-card"><a class="card-link" href="${href}" aria-label="Открыть плейлист «${escapeHTML(playlist.title || "Без названия")}»">${cover}<span class="card-play" aria-hidden="true">↗</span><div class="card-meta"><span class="platform-label">${escapeHTML(platformName(playlist.platform))}</span><span>${date ? escapeHTML(date) : "НАША ПОДБОРКА"}</span></div><h3 class="card-title">${escapeHTML(playlist.title || "Без названия")}</h3><p class="card-description">${description}</p></a></article>`;
      }).join("");
      empty.hidden = matches.length > 0;
      count.textContent = String(playlists.length).padStart(2, "0");
    };

    search.addEventListener("input", render);
    document.querySelectorAll(".filter-button").forEach((button) => {
      button.addEventListener("click", () => {
        activePlatform = button.dataset.platform;
        document.querySelectorAll(".filter-button").forEach((item) => {
          const selected = item === button;
          item.classList.toggle("is-active", selected);
          item.setAttribute("aria-pressed", String(selected));
        });
        render();
      });
    });
    render();
  }

  const detail = document.querySelector("#playlist-detail");
  if (detail) {
    const id = new URLSearchParams(window.location.search).get("id");
    const index = playlists.findIndex((playlist) => playlist.id === id);
    if (index < 0) {
      detail.innerHTML = `<section class="not-found"><p class="eyebrow">404 · НЕ НАШЛИ ТРЕК</p><h1>Такого плейлиста нет.</h1><p>Возможно, ссылка устарела или в адресе опечатка.</p><a class="hero-cta" href="index.html">Вернуться к подборкам <span aria-hidden="true">↗</span></a></section>`;
      return;
    }

    const playlist = playlists[index];
    const title = escapeHTML(playlist.title || "Без названия");
    const externalUrl = safeUrl(playlist.url);
    const tracks = Array.isArray(playlist.tracks) ? [...playlist.tracks].sort((a, b) => Number(a.position) - Number(b.position)) : [];
    const trackRows = tracks.map((track, trackIndex) => {
      const trackUrl = safeUrl(track.url);
      const link = trackUrl ? `<a class="track-link" href="${escapeHTML(trackUrl)}" target="_blank" rel="noopener noreferrer" aria-label="Открыть трек «${escapeHTML(track.title || "Без названия") }» на ${escapeHTML(platformName(playlist.platform))}">↗</a>` : "";
      return `<li class="track-row"><span class="track-position">${String(Number(track.position) || trackIndex + 1).padStart(2, "0")}</span><span><span class="track-name">${escapeHTML(track.title || "Без названия")}</span><span class="track-artist">${escapeHTML(track.artist || "Неизвестный исполнитель")}</span></span><span class="track-duration">${duration(track.duration)}</span>${link}</li>`;
    }).join("");
    const externalLink = externalUrl ? `<a class="detail-open" href="${escapeHTML(externalUrl)}" target="_blank" rel="noopener noreferrer">Открыть на ${escapeHTML(platformName(playlist.platform))} <span aria-hidden="true">↗</span></a>` : "";
    detail.innerHTML = `<a class="back-link" href="index.html"><span aria-hidden="true">←</span> Все плейлисты</a><section class="detail-hero">${artwork(playlist, index, true)}<div class="detail-copy"><p class="eyebrow"><span class="live-dot"></span> ${escapeHTML(platformName(playlist.platform))}${playlist.created_at ? ` · ${escapeHTML(dateLabel(playlist.created_at))}` : ""}</p><h1>${title}</h1><p class="detail-byline">Собрал(а) <strong>${escapeHTML(playlist.author || "Аноним")}</strong></p>${playlist.description ? `<p class="detail-description">${escapeHTML(playlist.description)}</p>` : ""}${externalLink}</div></section><section class="tracks-section" aria-labelledby="tracks-title"><div class="tracks-heading"><h2 id="tracks-title">Треклист</h2><span>${String(tracks.length).padStart(2, "0")} ${tracks.length === 1 ? "ТРЕК" : "ТРЕКОВ"}</span></div>${tracks.length ? `<ol class="track-list">${trackRows}</ol>` : `<p class="no-tracks">Треклист пока не добавлен. Загляни в сам плейлист на ${escapeHTML(platformName(playlist.platform))}.</p>`}</section>`;
    document.title = `${playlist.title || "Плейлист"} — Классная частота`;
  }
})();
