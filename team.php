<?php include 'includes/header.php'; ?>
<link rel="stylesheet" href="assets/css/team.css">

<section class="team-section">
  <h1>Meet Our Team</h1>
  <p>We’re proud to work with creative minds who bring Madeit to life.</p>

  <div class="team-grid">
    <?php
    $team = [
      ["name" => "Aavash", "role" => "Alxi", "img" => "team1.jpg", "bio" => "Visionary behind Madeit and a strong advocate for handmade art."],
      ["name" => "Supriya", "role" => "Alxi", "img" => "team2.jpg", "bio" => "Creative strategist with a passion for artisan storytelling."],
      ["name" => "Pradip", "role" => "Alxi", "img" => "team3.jpg", "bio" => "Leads platform development with cutting-edge technologies."],
      ["name" => "Luis.", "role" => "Alxi", "img" => "team4.jpg", "bio" => "Supports creators throughout their Madeit journey."],
      ["name" => "Nish.", "role" => "Alxi", "img" => "team5.jpg", "bio" => "Ensures every customer has a smooth shopping experience."]
    ];

    foreach ($team as $member): ?>
      <div class="team-card" onclick="showModal('<?= $member['name'] ?>', '<?= $member['role'] ?>', '<?= $member['img'] ?>', '<?= $member['bio'] ?>')">
        <img src="assets/images/<?= $member['img'] ?>" alt="<?= $member['name'] ?>">
        <h3><?= $member['name'] ?></h3>
        <p><?= $member['role'] ?></p>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- Modal -->
<div id="teamModal" class="team-modal hidden">
  <div class="modal-content">
    <span class="close" onclick="closeModal()">×</span>
    <img id="modalImg" src="" alt="">
    <h2 id="modalName"></h2>
    <p id="modalRole"></p>
    <p id="modalBio"></p>
  </div>
</div>

<script>
function showModal(name, role, img, bio) {
  document.getElementById('modalName').textContent = name;
  document.getElementById('modalRole').textContent = role;
  document.getElementById('modalImg').src = "assets/images/" + img;
  document.getElementById('modalBio').textContent = bio;
  document.getElementById('teamModal').classList.remove('hidden');
}
function closeModal() {
  document.getElementById('teamModal').classList.add('hidden');
}
</script>

<?php include 'includes/footer.php'; ?>
