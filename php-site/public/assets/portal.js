const searchInput = document.querySelector("#playlist-search");
const filterButtons = [...document.querySelectorAll(".filter-button")];
const cards = [...document.querySelectorAll(".playlist-card")];
const emptyState = document.querySelector("#empty-state");
let activePlatform = "all";

function renderPlaylistFilters() {
  const query = (searchInput?.value || "").trim().toLocaleLowerCase("ru");
  let visibleCount = 0;

  cards.forEach((card) => {
    const matchesText = !query || card.dataset.search.includes(query);
    const matchesPlatform = activePlatform === "all" || card.dataset.platform === activePlatform;
    const isVisible = matchesText && matchesPlatform;
    card.hidden = !isVisible;
    if (isVisible) visibleCount += 1;
  });

  if (emptyState) emptyState.hidden = visibleCount > 0;
}

searchInput?.addEventListener("input", renderPlaylistFilters);
filterButtons.forEach((button) => {
  button.addEventListener("click", () => {
    activePlatform = button.dataset.platform || "all";
    filterButtons.forEach((item) => {
      const selected = item === button;
      item.classList.toggle("is-active", selected);
      item.setAttribute("aria-pressed", String(selected));
    });
    renderPlaylistFilters();
  });
});
