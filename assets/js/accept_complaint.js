document.addEventListener("DOMContentLoaded", () => {
    const acceptButton = document.getElementById("accept-complaint-button");
    if (acceptButton) {
        acceptButton.addEventListener("click", () => {
            const confirmationModal = document.getElementById("confirmation-modal");
            if (confirmationModal) {
                confirmationModal.classList.add("trustap-modal-show");
            }
        });
    }

    const confirmNoButton = document.getElementById("confirm-no");
    if (confirmNoButton) {
        confirmNoButton.addEventListener("click", () => {
            const confirmationModal = document.getElementById("confirmation-modal");
            if (confirmationModal) {
                confirmationModal.classList.remove("trustap-modal-show");
            }
        });
    }

    const confirmYesButton = document.getElementById("confirm-yes");
    if (confirmYesButton) {
        confirmYesButton.addEventListener("click", () => {
            const confirmationModal = document.getElementById("confirmation-modal");
            if (confirmationModal) {
                confirmationModal.classList.remove("trustap-modal-show"); // Close modal
            }
            acceptComplaint();
        });
    }
});

function acceptComplaint() {
    const params = new Proxy(new URLSearchParams(window.location.search), {
        get: (searchParams, prop) => searchParams.get(prop),
    });
    let orderId = params.post;
    if (!orderId) {
        document.getElementById("response_message").innerHTML = "<p style='color: red;'>Order ID not found in URL.</p>";
        return;
    }

    fetch(apiUrl, {
        method: "POST",
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce
        },
        credentials: "include",
        body: JSON.stringify({ orderId })
    })
    .then(response => {
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        if (data.success) {
            document.getElementById("response_message").innerHTML = "<p style='color: green;'>Complaint accepted successfully! Refund issued.</p>";
            location.reload();
        } else {
            document.getElementById("response_message").innerHTML = "<p style='color: red;'>Failed to accept complaint. " + (data.message || "") + "</p>";
        }
    })
    .catch(error => {
        document.getElementById("response_message").innerHTML = `<p style='color: red;'>Error occurred: ${error.message}</p>`;
    });
}
