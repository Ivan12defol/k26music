const searchInput = document.querySelector("[data-admin-search]");
const trackItems = [...document.querySelectorAll("[data-admin-search-item]")];
const emptySearchState = document.querySelector("[data-admin-no-results]");
const searchStatus = document.querySelector("[data-admin-search-status]");

searchInput?.addEventListener("input", () => {
  const query = searchInput.value.trim().toLocaleLowerCase("ru");
  let visibleCount = 0;

  trackItems.forEach((item) => {
    const searchText = (item.dataset.search || "").toLocaleLowerCase("ru");
    const visible = searchText.includes(query);
    item.hidden = !visible;
    if (visible) visibleCount += 1;
  });

  if (emptySearchState) emptySearchState.hidden = visibleCount > 0;
  if (searchStatus) searchStatus.textContent = `Показано треков: ${visibleCount}`;
});
