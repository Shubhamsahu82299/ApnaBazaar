<!-- Sidebar: fixed to left, just below header -->
<div style="">
<div class="hh">
   <?php include('includes/side-menu.php'); ?> 
</div>
</div>
<style>
    /* Fixed Side Menu */
    .hh {
            position: fixed !important;
            
            left: 0;
            right: 0;
            z-index: 800;
            background: white;
          
        }
        
        /* Add padding to body to prevent content overlap */
        body {
            padding-top: 60px !important; /* 10px extra padding */
        }
        
        /* Mobile adjustments */
        @media (max-width: 768px) {
            .hh {\
            margin-bottom:0px;
            padding-bottom:0px;
                 position: fixed !important;
            top: 130px !important; /* 10px niche - 120px + 10px */
            left: 0;
            right: 0;
            z-index: 1000;
            background: #fff;
            opacity:0.97;
          
              font-weight: 600;
                top: 80px !important;
                z-index:10;/* 10px niche - 100px + 10px */
            }
            body {
                padding-top: 190px !important; /* 10px extra padding */
            }
        }
        </style>