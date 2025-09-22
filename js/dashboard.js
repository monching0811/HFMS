document.addEventListener("DOMContentLoaded", function () {
  // --- Profile Dropdown Logic ---
  const profileDropdown = document.getElementById("profile-dropdown");
  if (profileDropdown) {
    profileDropdown.addEventListener("click", function (event) {
      this.classList.toggle("active");
      event.stopPropagation();
    });
  } // Close dropdowns if the user clicks outside

  window.addEventListener("click", function (event) {
    if (profileDropdown) {
      profileDropdown.classList.remove("active");
    }
    const notificationsDropdown = document.getElementById(
      "notifications-dropdown"
    );
    if (notificationsDropdown && !event.target.closest(".notification-icon")) {
      notificationsDropdown.style.display = "none";
    }
  });

  // --- Consolidated and Real-time Notification Logic ---
  const notificationIcon = document.getElementById("notification-icon");
  const notificationsDropdown = document.getElementById(
    "notifications-dropdown"
  );
  const notificationList = document.getElementById("notification-list");
  const notificationCount = document.getElementById("notification-count");
  const markAllReadLink = document.getElementById("mark-all-read");

  // Asynchronous function to fetch and display notifications
  async function fetchNotifications() {
    try {
      const response = await fetch("get_notifications.php");
      const data = await response.json();

      if (data.success) {
        notificationList.innerHTML = ""; // Clear existing list

        if (data.count > 0) {
          notificationCount.textContent = data.count;
          notificationCount.style.display = "block";
          data.notifications.forEach((notification) => {
            const listItem = document.createElement("li");
            listItem.textContent = notification.message;
            if (notification.is_read == 0) {
              listItem.classList.add("unread");
            }
            notificationList.appendChild(listItem);
          });
        } else {
          notificationCount.style.display = "none";
          const noNotificationsItem = document.createElement("li");
          noNotificationsItem.textContent = "No new notifications.";
          notificationList.appendChild(noNotificationsItem);
        }
      }
    } catch (error) {
      console.error("Error fetching notifications:", error);
    }
  }

  // Toggle notifications dropdown
  if (notificationIcon) {
    notificationIcon.addEventListener("click", function (event) {
      notificationsDropdown.style.display =
        notificationsDropdown.style.display === "block" ? "none" : "block";
      event.stopPropagation();
    });
  }

  // Mark all notifications as read
  if (markAllReadLink) {
    markAllReadLink.addEventListener("click", async function (event) {
      event.preventDefault();
      try {
        const response = await fetch("mark_notifications_read.php");
        const data = await response.json();
        if (data.success) {
          fetchNotifications(); // Update UI after marking as read
        }
      } catch (error) {
        console.error("Error marking notifications as read:", error);
      }
    });
  }

  // Fetch notifications immediately and then every 30 seconds
  fetchNotifications();
  setInterval(fetchNotifications, 30000);

  // --- Disbursement History Logic (NEWLY ADDED) ---
  const disbursementTableBody = document.getElementById(
    "disbursement-table-body"
  );

  async function fetchDisbursementHistory() {
    if (!disbursementTableBody) {
      return;
    }

    try {
      const response = await fetch("get_disbursements.php");
      const data = await response.json();

      if (data.success) {
        disbursementTableBody.innerHTML = ""; // Clear existing rows
        if (data.data.length > 0) {
          data.data.forEach((disbursement) => {
            const row = document.createElement("tr");
            row.innerHTML = `
                            <td>${disbursement.id}</td>
                            <td>${disbursement.request_id || "N/A"}</td>
                            <td>₱${parseFloat(disbursement.amount).toFixed(
                              2
                            )}</td>
                            <td>${disbursement.description}</td>
                            <td>${disbursement.disbursement_status}</td>
                            <td>${disbursement.disbursed_by}</td>
                            <td>${new Date(
                              disbursement.created_at
                            ).toLocaleDateString()}</td>
                            <td><a href="view-disbursement.php?id=${
                              disbursement.id
                            }" class="view-details-btn">View Details</a></td>
                        `;
            disbursementTableBody.appendChild(row);
          });
        } else {
          const noRows = document.createElement("tr");
          noRows.innerHTML = `<td colspan="8" class="text-center">No disbursements found.</td>`;
          disbursementTableBody.appendChild(noRows);
        }
      } else {
        console.error("Error fetching disbursement history:", data.message);
      }
    } catch (error) {
      console.error("Fetch error:", error);
    }
  }

  // Call the function on page load
  fetchDisbursementHistory();

  // --- Other existing logic ---

  const submitBtn = document.getElementById("submit-request-btn");
  if (submitBtn) {
    submitBtn.addEventListener("click", () => {
      window.location.href = "submit-request.php";
    });
  }

  const searchBar = document.getElementById("search-bar");
  const statusFilter = document.getElementById("status-filter");
  const tableRows = document.querySelectorAll("#requests-table-body tr");

  function filterTable() {
    const searchText = searchBar.value.toLowerCase();
    const status = statusFilter.value;

    tableRows.forEach((row) => {
      const id = row.cells[0].textContent.toLowerCase();
      const type = row.cells[3].textContent.toLowerCase();
      const rowStatus = row.dataset.status;

      const matchesSearch =
        id.includes(searchText) || type.includes(searchText);
      const matchesStatus = status === "" || rowStatus === status;

      if (matchesSearch && matchesStatus) {
        row.style.display = "";
      } else {
        row.style.display = "none";
      }
    });
  }

  if (searchBar) {
    searchBar.addEventListener("keyup", filterTable);
  }
  if (statusFilter) {
    statusFilter.addEventListener("change", filterTable);
  } // --- JavaScript Alerts for success and error messages on the submit page ---

  const successMessage = document.getElementById("success-message");
  const errorMessage = document.getElementById("error-message");

  if (successMessage) {
    alert(successMessage.textContent.trim());
  }

  if (errorMessage) {
    alert(errorMessage.textContent.trim());
  } // --- NEW: Confirmation Dialogs --- // 1. Log Out Confirmation

  const logoutLink = document.querySelector(
    '.dropdown-menu a[href="logout.php"]'
  );
  if (logoutLink) {
    logoutLink.addEventListener("click", function (event) {
      if (!confirm("Are you sure you want to log out?")) {
        event.preventDefault(); // Stop the logout if the user clicks Cancel
      }
    });
  } // 2. Submit Request Confirmation

  const requestForm = document.getElementById("request-form");
  if (requestForm) {
    requestForm.addEventListener("submit", function (event) {
      if (!confirm("Are you sure you want to submit this request?")) {
        event.preventDefault(); // Stop the form from submitting
      }
    });
  } // 3. Cancel Button Confirmation

  const cancelButton = document.querySelector(".back-button");
  if (cancelButton) {
    cancelButton.addEventListener("click", function (event) {
      if (
        !confirm(
          "Any unsaved changes will be lost. Are you sure you want to cancel?"
        )
      ) {
        event.preventDefault(); // Stop the redirection
      }
    });
  } // --- Accountant Dashboard Logic (NEWLY ADDED) ---

  const modal = document.getElementById("actionModal");
  const modalTitle = document.getElementById("modal-title");
  const requestIdInput = document.getElementById("requestId");
  const requestStatusInput = document.getElementById("requestStatus");
  const commentsInput = document.getElementById("comments");
  const actionForm = document.getElementById("actionForm");
  const modalSubmitBtn = document.getElementById("modal-submit-btn");
  const closeBtn = document.querySelector(".close-btn"); // Function to open the modal

  function openModal(title, status, requestId) {
    modalTitle.textContent = title;
    requestIdInput.value = requestId;
    requestStatusInput.value = status;
    modalSubmitBtn.textContent = status; // Change button text
    commentsInput.value = ""; // Clear comments
    modal.style.display = "block";
  } // Event listeners for Approve and Reject buttons

  document.querySelectorAll(".approve-btn").forEach((button) => {
    button.addEventListener("click", () => {
      const requestId = button.getAttribute("data-id");
      openModal("Approve Request", "Approved", requestId);
    });
  });

  document.querySelectorAll(".reject-btn").forEach((button) => {
    button.addEventListener("click", () => {
      const requestId = button.getAttribute("data-id");
      openModal("Reject Request", "Rejected", requestId);
    });
  }); // Close modal when close button is clicked

  if (closeBtn) {
    closeBtn.addEventListener("click", () => {
      modal.style.display = "none";
    });
  } // Close modal when clicking outside of it

  window.addEventListener("click", (event) => {
    if (event.target == modal) {
      modal.style.display = "none";
    }
  }); // Handle form submission inside the modal

  if (actionForm) {
    actionForm.addEventListener("submit", (event) => {
      event.preventDefault();

      const formData = new FormData(actionForm); // Disable button to prevent multiple submissions

      modalSubmitBtn.disabled = true;

      fetch("update_request_status.php", {
        method: "POST",
        body: formData,
      })
        .then((response) => response.json())
        .then((data) => {
          if (data.success) {
            alert(data.message);
            modal.style.display = "none";
            window.location.reload(); // Reload the page to show the updated status
          } else {
            alert("Error: " + data.message);
          }
        })
        .catch((error) => {
          console.error("Error:", error);
          alert("An error occurred. Please try again.");
        })
        .finally(() => {
          modalSubmitBtn.disabled = false;
        });
    });
  }
});
