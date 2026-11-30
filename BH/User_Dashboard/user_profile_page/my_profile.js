const initialProfileData = window.SERVER_PROFILE_DATA || {};

const form = document.getElementById("profileForm");
const skillInput = document.getElementById("skillInput");
const skillsList = document.getElementById("skillsList");
const skillsCsvInput = document.getElementById("skillsCsvInput");
const successMessage = document.getElementById("successMessage");

let skills = Array.isArray(initialProfileData.skills)
    ? [...initialProfileData.skills]
    : [];

const textFields = [
    "firstName",
    "lastName",
    "middleName",
    "birthDate",
    "gender",
    "userRole",
    "address",
    "email",
    "phone",
    "emergencyContact",
    "emergencyPhone",
    "relationship",
    "preferredTime",
    "volunteerStatus"
];

// SYNC HIDDEN SKILLS INPUT FOR PHP SUBMISSION
function syncSkillsHiddenInput() {
    if (skillsCsvInput) {
        skillsCsvInput.value = skills.join(", ");
    }
}

// LOAD SAVED PROFILE FROM SERVER DATA
function loadProfile() {
    textFields.forEach(function (field) {
        const element = document.getElementById(field);
        if (element && initialProfileData[field] !== undefined) {
            element.value = initialProfileData[field];
        }
    });

    skills = Array.isArray(initialProfileData.skills)
        ? [...initialProfileData.skills]
        : [];

    document.querySelectorAll('input[name="availability[]"]').forEach(function (checkbox) {
        checkbox.checked =
            Array.isArray(initialProfileData.availability) &&
            initialProfileData.availability.includes(checkbox.value);
    });

    renderSkills();
    updateProfileDisplay();
}

// ADD VOLUNTEER SKILL
function addSkill() {
    const skill = skillInput.value.trim();

    if (skill === "") {
        alert("Please enter a skill first.");
        skillInput.focus();
        return;
    }

    const exists = skills.some(function (item) {
        return item.toLowerCase() === skill.toLowerCase();
    });

    if (exists) {
        alert("This skill has already been added.");
        skillInput.value = "";
        return;
    }

    skills.push(skill);
    skillInput.value = "";
    renderSkills();
}

// ALLOW ENTER KEY TO ADD SKILL
skillInput.addEventListener("keydown", function (event) {
    if (event.key === "Enter") {
        event.preventDefault();
        addSkill();
    }
});

// DISPLAY SKILLS
function renderSkills() {
    skillsList.innerHTML = "";
    syncSkillsHiddenInput();

    if (skills.length === 0) {
        const empty = document.createElement("span");
        empty.className = "empty-skills";
        empty.textContent = "No skills added yet.";
        skillsList.appendChild(empty);
        return;
    }

    skills.forEach(function (skill, index) {
        const tag = document.createElement("span");
        tag.className = "skill-tag";

        const skillName = document.createElement("span");
        skillName.textContent = skill;

        const removeButton = document.createElement("button");
        removeButton.type = "button";
        removeButton.className = "remove-skill";
        removeButton.textContent = "×";
        removeButton.setAttribute("aria-label", "Remove " + skill);

        removeButton.addEventListener("click", function () {
            removeSkill(index);
        });

        tag.appendChild(skillName);
        tag.appendChild(removeButton);
        skillsList.appendChild(tag);
    });
}

// REMOVE SKILL
function removeSkill(index) {
    skills.splice(index, 1);
    renderSkills();
}

// UPDATE HEADER NAME, ROLE, AND AVATAR PREVIEW
function updateProfileDisplay() {
    const firstName = document.getElementById("firstName").value.trim();
    const middleName = document.getElementById("middleName").value.trim();
    const lastName = document.getElementById("lastName").value.trim();
    const roleVal = document.getElementById("userRole").value;

    const fullName = [firstName, middleName, lastName].filter(Boolean).join(" ");
    const displayName = fullName || "Registered User";
    const initial = firstName ? firstName.charAt(0).toUpperCase() : "U";
    const roleLabel = roleVal === "Both" ? "Resident and Volunteer" : (roleVal || "Community Member");

    const headerNameEl = document.getElementById("headerName");
    const headerAvatarEl = document.getElementById("headerAvatar");
    const headerRoleEl = document.getElementById("headerRole");

    if (headerNameEl) headerNameEl.textContent = displayName;
    if (headerAvatarEl) headerAvatarEl.textContent = initial;
    if (headerRoleEl) headerRoleEl.textContent = roleLabel;
}

// VALIDATE & SUBMIT TO MYSQL
form.addEventListener("submit", function (event) {
    const firstName = document.getElementById("firstName").value.trim();
    const lastName = document.getElementById("lastName").value.trim();
    const email = document.getElementById("email").value.trim();

    if (!firstName || !lastName || !email) {
        event.preventDefault();
        alert("First Name, Last Name, and Email Address are required.");
        return;
    }

    syncSkillsHiddenInput();
});

// RESET TO LAST SAVED PROFILE FROM SERVER
function resetProfile() {
    const confirmed = confirm(
        "Discard your unsaved changes and restore your saved profile?"
    );

    if (!confirmed) {
        return;
    }

    loadProfile();
    if (successMessage) {
        successMessage.classList.remove("show");
    }
}

// UPDATE NAME & ROLE PREVIEW WHILE TYPING
document.getElementById("firstName").addEventListener("input", updateProfileDisplay);
document.getElementById("middleName").addEventListener("input", updateProfileDisplay);
document.getElementById("lastName").addEventListener("input", updateProfileDisplay);
document.getElementById("userRole").addEventListener("change", updateProfileDisplay);

// AUTO-HIDE SERVER FLASH BANNER AFTER 4 SECONDS
if (successMessage && successMessage.classList.contains("show")) {
    setTimeout(function () {
        successMessage.classList.remove("show");
    }, 4500);
}

// INITIALIZE PAGE
loadProfile();